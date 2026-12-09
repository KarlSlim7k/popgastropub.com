<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoStatusService
{
    public const TRANSITIONS = [
        'pendiente' => ['confirmado', 'cancelado'],
        'confirmado' => ['en_preparacion', 'cancelado'],
        'en_preparacion' => ['listo', 'cancelado'],
        'listo' => ['en_camino', 'entregado', 'cancelado'],
        'en_camino' => ['entregado', 'cancelado'],
        'entregado' => [],
        'cancelado' => [],
    ];

    /**
     * Cambia el estado con el pedido bloqueado, para que dos clics simultáneos
     * no dupliquen historial ni acrediten dos veces.
     *
     * @param  array{estado: string, tiempo_estimado_min?: ?int, motivo_cancelacion?: ?string}  $datos
     * @return array{pedido: Pedido, cambiado: bool}
     */
    public static function cambiar(int $pedidoId, array $datos, User $user): array
    {
        return DB::transaction(function () use ($pedidoId, $datos, $user) {
            $pedido = Pedido::whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            $pedido->load('itemsRelation');

            $nuevoEstado = $datos['estado'];
            $estadoAnterior = $pedido->estado;

            if ($estadoAnterior === $nuevoEstado) {
                return ['pedido' => $pedido, 'cambiado' => false];
            }

            self::validar($pedido, $nuevoEstado, $datos, $user);

            $updateData = ['estado' => $nuevoEstado];
            if (isset($datos['tiempo_estimado_min'])) {
                $updateData['tiempo_estimado_min'] = (int) $datos['tiempo_estimado_min'];
            }

            $now = now();
            // H6: con cobro_oficina, "pagado" lo marca solo PagoService; entregar ya no lo toca.
            $cobroOficina = PedidoConfigService::cobroOficinaActivo();
            match ($nuevoEstado) {
                'confirmado' => $updateData['confirmado_at'] = $pedido->confirmado_at ?? $now,
                'en_preparacion' => $updateData['en_preparacion_at'] = $pedido->en_preparacion_at ?? $now,
                'listo' => $updateData['listo_at'] = $pedido->listo_at ?? $now,
                'en_camino' => $updateData['en_camino_at'] = $pedido->en_camino_at ?? $now,
                'entregado' => [
                    $updateData['entregado_at'] = $pedido->entregado_at ?? $now,
                    ! $cobroOficina ? $updateData['estado_pago'] = 'pagado' : null,
                ],
                'cancelado' => [
                    $updateData['cancelado_at'] = $pedido->cancelado_at ?? $now,
                    $updateData['motivo_cancelacion'] = trim((string) $datos['motivo_cancelacion']),
                ],
                default => null,
            };

            $pedido->update($updateData);

            if (in_array($nuevoEstado, ['listo', 'entregado'], true)) {
                $pedido->itemsRelation()
                    ->whereIn('estado', ['pendiente', 'preparando'])
                    ->update(['estado' => 'listo', 'listo_at' => $now]);
            }

            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => $user->id,
                'from_status' => $estadoAnterior,
                'to_status' => $nuevoEstado,
                'comentario' => $nuevoEstado === 'cancelado'
                    ? 'Cancelado: ' . $updateData['motivo_cancelacion']
                    : 'Estado actualizado a ' . $nuevoEstado,
            ]);

            if ($nuevoEstado === 'cancelado') {
                // F6: las ventas de bebida aún pendientes de este pedido dejan de contar.
                app(AtribucionBebidaService::class)->rechazarPendientes($pedido, $user);
            }

            if ($nuevoEstado === 'entregado') {
                foreach ($pedido->itemsRelation as $item) {
                    if ($item->producto_id) {
                        Producto::where('id', $item->producto_id)->increment('pedidos_count', max(1, (int) $item->cantidad));
                    }
                }
                // Con cobro_oficina los puntos los acredita el listener de PedidoCobrado.
                if (! $cobroOficina) {
                    app(PuntosService::class)->asignarPuntosPorPedido($pedido);
                }
            }

            return ['pedido' => $pedido, 'cambiado' => true];
        });
    }

    private static function validar(Pedido $pedido, string $nuevoEstado, array $datos, User $user): void
    {
        $allowed = self::TRANSITIONS[$pedido->estado] ?? [];
        if (! in_array($nuevoEstado, $allowed, true)) {
            throw ValidationException::withMessages([
                'estado' => ["Transición inválida de '{$pedido->estado}' a '{$nuevoEstado}'."],
            ]);
        }

        if ($nuevoEstado === 'en_camino' && $pedido->tipo_entrega === 'recoger') {
            throw ValidationException::withMessages([
                'estado' => ['Un pedido para recoger en sucursal no puede marcarse como en camino.'],
            ]);
        }

        if ($nuevoEstado === 'en_camino' && $pedido->tipo_entrega === 'mesa') {
            throw ValidationException::withMessages([
                'estado' => ['Un pedido de mesa no puede marcarse como en camino.'],
            ]);
        }

        if (in_array($nuevoEstado, ['en_camino', 'entregado'], true) && $pedido->metodo_pago === 'transferencia' && $pedido->pago_validado_at === null) {
            throw ValidationException::withMessages([
                'estado' => ['No se puede avanzar el pedido con pago por transferencia sin antes validar el comprobante de pago.'],
            ]);
        }

        // Cancelar con pagos vigentes implica un reembolso: solo quien tenga el permiso.
        if ($nuevoEstado === 'cancelado'
            && ! $user->hasPermission('pedidos.cancelar_cobrado')
            && $pedido->pagos()->whereNull('anulado_at')->exists()) {
            abort(403, 'Solo un administrador puede cancelar un pedido que ya tiene pagos.');
        }

        if ($nuevoEstado === 'cancelado' && empty(trim((string) ($datos['motivo_cancelacion'] ?? '')))) {
            throw ValidationException::withMessages([
                'motivo_cancelacion' => ['El motivo de cancelación es obligatorio.'],
            ]);
        }
    }
}

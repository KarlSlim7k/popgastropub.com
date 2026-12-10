<?php

namespace App\Services;

use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\PedidoStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PedidoCreator
{
    /**
     * Guarda el pedido, sus ítems y su primer registro de historial en una sola transacción.
     * Los precios vienen de PedidoPricingService, nunca del cliente.
     *
     * @param  array  $datos  Datos ya validados del pedido.
     * @param  array  $pricing  Resultado de PedidoPricingService::calculate().
     * @param  ?User  $capturadoPor  Personal que captura: el pedido nace confirmado.
     * @return array{pedido: Pedido, tracking_token: string}
     */
    public static function create(
        array $datos,
        array $pricing,
        ?User $user,
        ?string $comprobantePath = null,
        ?User $capturadoPor = null
    ): array
    {
        return DB::transaction(function () use ($datos, $pricing, $user, $comprobantePath, $capturadoPor) {
            $estado = $capturadoPor ? 'confirmado' : 'pendiente';

            $folio = 'POP-' . strtoupper(Str::random(6));
            while (Pedido::where('folio', $folio)->exists()) {
                $folio = 'POP-' . strtoupper(Str::random(6));
            }

            $tipoEntrega = $datos['tipo_entrega'];
            $metodoPago = $datos['metodo_pago'];
            $trackingToken = Str::random(64);
            $config = PedidoConfigService::getGroup();
            $tiempoEstimado = $tipoEntrega === 'domicilio'
                ? (int) ($config['tiempo_estimado_domicilio_min'] ?? 40)
                : (int) ($config['tiempo_estimado_recoger_min'] ?? 20);

            $pedido = Pedido::create([
                'user_id' => $user?->id,
                'folio' => $folio,
                'tracking_token' => $trackingToken,
                'tipo_entrega' => $tipoEntrega,
                'cliente_nombre' => $datos['cliente_nombre'],
                'cliente_telefono' => $datos['cliente_telefono'] ?? null,
                'cliente_email' => $datos['cliente_email'] ?? $user?->email,
                'zona_id' => $datos['zona_id'] ?? null,
                'zona_nombre' => $pricing['zona_nombre'],
                'direccion_calle' => $datos['direccion_calle'] ?? null,
                'direccion_colonia' => $datos['direccion_colonia'] ?? null,
                'direccion_referencias' => $datos['direccion_referencias'] ?? null,
                'ubicacion_lat' => $datos['ubicacion_lat'] ?? null,
                'ubicacion_lng' => $datos['ubicacion_lng'] ?? null,
                'subtotal' => $pricing['subtotal'],
                'costo_envio' => $pricing['costo_envio'],
                'descuento' => $pricing['descuento'],
                'total' => $pricing['total'],
                'metodo_pago' => $metodoPago,
                'estado_pago' => $metodoPago === 'transferencia' ? 'por_validar' : 'pendiente',
                'pago_con' => $datos['pago_con'] ?? null,
                'cambio' => $pricing['cambio'],
                'comprobante_path' => $comprobantePath,
                'transferencia_referencia' => $datos['transferencia_referencia'] ?? null,
                'tiempo_estimado_min' => $tiempoEstimado,
                'estado' => $estado,
                'confirmado_at' => $capturadoPor ? now() : null,
                'canal_origen' => $datos['canal_origen'] ?? 'web',
                'mesa_id' => $datos['mesa_id'] ?? null,
                'mesero_id' => $datos['mesero_id'] ?? null,
                'capturado_por_user_id' => $capturadoPor?->id,
                'idempotency_key' => $datos['idempotency_key'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'items' => $pricing['processed_items'],
            ]);

            self::guardarItems($pedido, $pricing['processed_items']);

            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => ($capturadoPor ?? $user)?->id,
                'from_status' => null,
                'to_status' => $estado,
                'comentario' => $capturadoPor
                    ? 'Pedido capturado por ' . $capturadoPor->name . '.'
                    : 'Pedido en línea creado por el cliente.',
            ]);

            return [
                'pedido' => $pedido->load(['itemsRelation', 'statusLogs']),
                'tracking_token' => $trackingToken,
            ];
        });
    }

    /** @param  array  $items  processed_items de PedidoPricingService. */
    public static function guardarItems(Pedido $pedido, array $items, int $ronda = 1): void
    {
        // Snapshot de la estación (cocina/barra): producto, tipo de bebida o categoría.
        $estaciones = KdsService::estacionesDeProductos(array_column($items, 'producto_id'));

        foreach ($items as $item) {
            $estacion = $estaciones[$item['producto_id'] ?? 0] ?? 'cocina';
            // F6: la bebida hereda el mesero del pedido; se puede reasignar por ítem.
            PedidoItem::create(['pedido_id' => $pedido->id, 'estacion' => $estacion, 'estado' => 'pendiente', 'mesero_id' => $pedido->mesero_id, 'ronda' => $ronda] + $item);
        }
    }
}

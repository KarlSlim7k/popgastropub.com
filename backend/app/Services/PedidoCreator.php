<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\PedidoStatusLog;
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
     * @return array{pedido: Pedido, tracking_token: string}
     */
    public static function create(array $datos, array $pricing, ?\App\Models\User $user, ?string $comprobantePath = null): array
    {
        return DB::transaction(function () use ($datos, $pricing, $user, $comprobantePath) {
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
                'cliente_telefono' => $datos['cliente_telefono'],
                'cliente_email' => $datos['cliente_email'] ?? $user?->email,
                'zona_id' => $datos['zona_id'] ?? null,
                'zona_nombre' => $pricing['zona_nombre'],
                'direccion_calle' => $datos['direccion_calle'] ?? null,
                'direccion_colonia' => $datos['direccion_colonia'] ?? null,
                'direccion_referencias' => $datos['direccion_referencias'] ?? null,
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
                'estado' => 'pendiente',
                'notas' => $datos['notas'] ?? null,
                'items' => $pricing['processed_items'],
            ]);

            self::guardarItems($pedido, $pricing['processed_items']);

            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => $user?->id,
                'from_status' => null,
                'to_status' => 'pendiente',
                'comentario' => 'Pedido en línea creado por el cliente.',
            ]);

            return [
                'pedido' => $pedido->load(['itemsRelation', 'statusLogs']),
                'tracking_token' => $trackingToken,
            ];
        });
    }

    /** @param  array  $items  processed_items de PedidoPricingService. */
    public static function guardarItems(Pedido $pedido, array $items): void
    {
        foreach ($items as $item) {
            PedidoItem::create(['pedido_id' => $pedido->id] + $item);
        }
    }
}

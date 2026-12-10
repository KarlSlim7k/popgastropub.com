<?php

namespace App\Http\Resources;

use App\Services\ComandaService;
use App\Services\LoyaltyConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PedidoResource extends JsonResource
{
    public const ESTADO_LABELS = [
        'pendiente' => 'Recibido / Pendiente',
        'confirmado' => 'Confirmado',
        'en_preparacion' => 'En preparación',
        'listo' => 'Listo',
        'en_camino' => 'En camino',
        'entregado' => 'Entregado',
        'cancelado' => 'Cancelado',
    ];

    public function toArray(Request $request): array
    {
        $addressParts = array_filter([
            $this->direccion_calle,
            $this->direccion_colonia,
            $this->zona_nombre,
        ]);

        $itemsPayload = $this->whenLoaded('itemsRelation', function () use ($request) {
            $verMesero = (bool) $request->user()?->hasPermission('pedidos.ver_tablero');

            return $this->itemsRelation->map(function ($item) use ($verMesero) {
                $selected = is_array($item->opciones_seleccionadas) ? $item->opciones_seleccionadas : [];
                $optionsAlias = array_map(function ($opt) {
                    return [
                        'group_name' => $opt['nombre_grupo'] ?? $opt['group_name'] ?? '',
                        'name' => $opt['nombre_opcion'] ?? $opt['name'] ?? '',
                        'price_extra' => (float) ($opt['precio_extra'] ?? 0),
                    ];
                }, $selected);

                $resumen = implode(', ', array_map(
                    fn ($o) => ($o['group_name'] ? "{$o['group_name']}: " : '') . $o['name'],
                    $optionsAlias
                ));

                return [
                    'id' => $item->id,
                    'producto_id' => $item->producto_id,
                    'nombre_snapshot' => $item->nombre_snapshot,
                    'nombre' => $item->nombre_snapshot,
                    'categoria_snapshot' => $item->categoria_snapshot,
                    'cantidad' => $item->cantidad,
                    'precio_base' => (float) $item->precio_base,
                    'precio_opciones' => (float) $item->precio_opciones,
                    'precio_unitario' => (float) $item->precio_unitario,
                    'subtotal' => (float) $item->subtotal,
                    'opciones_seleccionadas' => $selected,
                    'options' => $optionsAlias,
                    'opciones_resumen' => $resumen ?: null,
                    'notas_item' => $item->notas_item,
                    'notas' => $item->notas_item,
                    'mesero_id' => $verMesero ? $item->mesero_id : null,
                    'estacion' => $item->estacion,
                    'estado' => $item->estado ?? 'pendiente',
                    'listo_at' => $item->listo_at?->toIso8601String(),
                    'ronda' => (int) $item->ronda,
                ];
            })->values();
        }, $this->items ?? []);

        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'tipo_entrega' => $this->tipo_entrega,
            'canal_origen' => $this->canal_origen,
            'mesa' => $this->mesa ? ['id' => $this->mesa->id, 'nombre' => "Mesa {$this->mesa->numero}"] : null,
            'mesero' => $this->mesero ? ['id' => $this->mesero->id, 'nombre' => $this->mesero->nombre] : null,
            'repartidor' => $this->repartidor ? [
                'id' => $this->repartidor->id,
                'nombre' => $this->repartidor->name,
                'telefono' => $this->repartidor->phone,
            ] : null,
            'repartidor_ubicacion' => (
                $this->repartidor_lat !== null
                && $this->repartidor_lng !== null
                && (
                    $this->estado === 'en_camino'
                    || $request->user()?->hasPermission('pedidos.ver_tablero')
                    || ($request->user()?->id && $request->user()->id === $this->repartidor_id)
                )
            ) ? [
                'lat' => (float) $this->repartidor_lat,
                'lng' => (float) $this->repartidor_lng,
                'updated_at' => $this->repartidor_ubicacion_at?->toIso8601String(),
            ] : null,
            'estado' => $this->estado,
            'estado_label' => self::ESTADO_LABELS[$this->estado] ?? ucfirst((string) $this->estado),
            'estado_pago' => $this->estado_pago,
            'metodo_pago' => $this->metodo_pago,
            'cliente_nombre' => $this->cliente_nombre,
            'cliente_telefono' => $this->cliente_telefono,
            'cliente_email' => $this->cliente_email,
            'zona_id' => $this->zona_id,
            'zona_nombre' => $this->zona_nombre,
            'direccion_calle' => $this->direccion_calle,
            'direccion_colonia' => $this->direccion_colonia,
            'direccion_referencias' => $this->direccion_referencias,
            'ubicacion_lat' => $this->ubicacion_lat !== null ? (float) $this->ubicacion_lat : null,
            'ubicacion_lng' => $this->ubicacion_lng !== null ? (float) $this->ubicacion_lng : null,
            'ubicacion_maps_url' => ($this->ubicacion_lat !== null && $this->ubicacion_lng !== null)
                ? "https://www.google.com/maps?q={$this->ubicacion_lat},{$this->ubicacion_lng}"
                : null,
            'direccion_envio' => implode(', ', $addressParts),
            'referencias_domicilio' => $this->direccion_referencias,
            'subtotal' => (float) $this->subtotal,
            'costo_envio' => (float) $this->costo_envio,
            'descuento' => (float) $this->descuento,
            'total' => (float) $this->total,
            'pago_con' => $this->pago_con !== null ? (float) $this->pago_con : null,
            'cambio' => $this->cambio !== null ? (float) $this->cambio : null,
            'cobrado_at' => $this->cobrado_at?->toIso8601String(),
            // Montos de caja: solo para personal de tablero.
            'saldo' => $this->when($request->user()?->hasPermission('pedidos.ver_tablero'), fn () => $this->resource->saldo()),
            'pagos' => $this->when(
                $request->user()?->hasPermission('pedidos.ver_tablero') && $this->resource->relationLoaded('pagos'),
                fn () => PagoResource::collection($this->pagos)->resolve()
            ),
            'tiene_comprobante' => ! empty($this->comprobante_path),
            'transferencia_referencia' => $this->transferencia_referencia,
            'pago_validado_at' => $this->pago_validado_at?->toIso8601String(),
            'tiempo_estimado_min' => $this->tiempo_estimado_min,
            'puntos_ganados' => (int) $this->puntos_ganados,
            'puntos_estimados' => (int) floor((float) $this->total / 10),
            'puntos_acreditados_at' => $this->puntos_acreditados_at?->toIso8601String(),
            // Solo para personal: enlace que se imprime como QR en el ticket térmico.
            'reclamo' => $this->when(
                $request->user()?->hasPermission('pedidos.ver_tablero') && $this->resource->esReclamable(),
                fn () => [
                    'url' => rtrim((string) config('app.frontend_url', 'https://popgastropub.com'), '/')
                        . "/pedido/{$this->folio}/recibo?t={$this->tracking_token}",
                    'puntos' => LoyaltyConfig::pointsForAmount((float) $this->total),
                ]
            ),
            'notas' => $this->notas,
            'motivo_cancelacion' => $this->motivo_cancelacion,
            'impreso_at' => $this->impreso_at?->toIso8601String(),
            'impresiones_count' => (int) $this->impresiones_count,
            'archivado_at' => $this->archivado_at?->toIso8601String(),
            'confirmado_at' => $this->confirmado_at?->toIso8601String(),
            'en_preparacion_at' => $this->en_preparacion_at?->toIso8601String(),
            'listo_at' => $this->listo_at?->toIso8601String(),
            'en_camino_at' => $this->en_camino_at?->toIso8601String(),
            'entregado_at' => $this->entregado_at?->toIso8601String(),
            'cancelado_at' => $this->cancelado_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'items' => $itemsPayload,
            'comandas' => $this->when(
                $request->user()?->hasPermission('pedidos.ver_tablero') && $this->resource->relationLoaded('itemsRelation'),
                fn () => ComandaService::estado($this->resource)
            ),
            'status_logs' => $this->whenLoaded('statusLogs', function () {
                return $this->statusLogs->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'from_status' => $log->from_status,
                        'to_status' => $log->to_status,
                        'comentario' => $log->comentario,
                        'changed_by' => $log->changed_by,
                        'created_at' => $log->created_at?->toIso8601String(),
                    ];
                })->values();
            }),
        ];
    }
}

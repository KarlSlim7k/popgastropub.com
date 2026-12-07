<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoItemsService
{
    /**
     * Agrega ítems (rondas) a un pedido abierto. Los ítems existentes conservan su
     * precio; los nuevos se calculan en el servidor.
     */
    public static function agregar(int $pedidoId, array $items, User $user): Pedido
    {
        return DB::transaction(function () use ($pedidoId, $items, $user) {
            $pedido = Pedido::whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if (in_array($pedido->estado, ['entregado', 'cancelado'], true)) {
                self::rechazar("No se pueden agregar productos a un pedido {$pedido->estado}.");
            }
            if ($pedido->estado_pago === 'pagado' || $pedido->metodo_pago === 'transferencia') {
                self::rechazar('No se pueden agregar productos a un pedido ya cobrado o pagado por transferencia.');
            }

            // 'recoger': el envío quedó fijado al crear el pedido y no se recalcula.
            $pricing = PedidoPricingService::calculate($items, 'recoger', null, $pedido->metodo_pago, null, interno: true);
            $ronda = (int) $pedido->itemsRelation()->max('ronda') + 1;
            PedidoCreator::guardarItems($pedido, $pricing['processed_items'], $ronda);

            $subtotal = round((float) $pedido->itemsRelation()->get()->sum(fn ($item) => (float) $item->subtotal), 2);
            $total = round($subtotal + (float) $pedido->costo_envio - (float) $pedido->descuento, 2);
            $pagoCon = $pedido->pago_con !== null && (float) $pedido->pago_con >= $total ? (float) $pedido->pago_con : null;

            $pedido->update([
                'subtotal' => $subtotal,
                'total' => $total,
                'pago_con' => $pagoCon,
                'cambio' => $pagoCon !== null ? round($pagoCon - $total, 2) : null,
                'items' => array_merge($pedido->items ?? [], $pricing['processed_items']),
            ]);

            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => $user->id,
                'from_status' => $pedido->estado,
                'to_status' => $pedido->estado,
                'comentario' => 'Productos agregados por ' . $user->name,
            ]);

            return $pedido;
        });
    }

    private static function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['pedido' => [$mensaje]]);
    }
}

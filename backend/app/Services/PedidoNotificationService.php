<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Mesero;
use App\Models\Pedido;
use App\Models\PushSubscription;
use App\Models\StaffNotification;
use App\Models\User;
use App\Support\Permissions;

class PedidoNotificationService
{
    public static function notifyNewOrder(Pedido $pedido): void
    {
        $tipoLabel = match ($pedido->tipo_entrega) {
            'domicilio' => 'A domicilio',
            'mesa' => 'En mesa',
            default => 'Para recoger',
        };
        $title = 'Nuevo Pedido #' . ($pedido->folio ?? $pedido->id);
        $body = sprintf('%s · Total: $%s MXN', $tipoLabel, number_format((float) $pedido->total, 2));

        try {
            $meseros = Mesero::where('activo', true)->get();
            foreach ($meseros as $mesero) {
                StaffNotification::send(
                    $mesero->id,
                    'new_order',
                    $title,
                    $body,
                    ['pedido_id' => $pedido->id, 'folio' => $pedido->folio]
                );
            }
        } catch (\Throwable) {
            // Do not fail order creation on notification error
        }

        try {
            $staffUserIds = User::whereIn('role', Permissions::rolesWith('pedidos.ver_tablero'))->pluck('id');
            if ($staffUserIds->isNotEmpty()) {
                $subs = PushSubscription::whereIn('user_id', $staffUserIds)
                    ->get(['endpoint', 'p256dh', 'auth'])
                    ->toArray();

                if (! empty($subs)) {
                    SendPushNotification::dispatch($subs, $title, $body, [
                        'pedido_id' => $pedido->id,
                        'folio' => $pedido->folio,
                        'url' => '/staff/pedidos',
                    ]);
                }
            }
        } catch (\Throwable) {
            // Do not fail order creation on push error
        }
    }

    public static function notifyStatusChange(Pedido $pedido): void
    {
        if (! $pedido->user_id) {
            return;
        }

        $estadoText = match ($pedido->estado) {
            'confirmado' => 'fue confirmado por cocina' . ($pedido->tiempo_estimado_min ? " (Est. {$pedido->tiempo_estimado_min} min)." : '.'),
            'en_preparacion' => 'se está preparando en cocina.',
            'listo' => $pedido->tipo_entrega === 'recoger' ? 'está listo para recoger en POP Perote.' : 'está listo para salir a entrega.',
            'en_camino' => 'va en camino a tu domicilio.',
            'entregado' => 'fue entregado. ¡Gracias por tu compra!',
            'cancelado' => 'fue cancelado. Motivo: ' . ($pedido->motivo_cancelacion ?? 'No especificado'),
            default => 'cambió a: ' . $pedido->estado,
        };

        try {
            $subs = PushSubscription::where('user_id', $pedido->user_id)
                ->get(['endpoint', 'p256dh', 'auth'])
                ->toArray();

            if (! empty($subs)) {
                SendPushNotification::dispatch(
                    $subs,
                    'Pedido #' . ($pedido->folio ?? $pedido->id) . ' — POP Perote',
                    'Tu pedido ' . $estadoText,
                    ['pedido_id' => $pedido->id, 'folio' => $pedido->folio]
                );
            }
        } catch (\Throwable) {
            // Do not fail status update on push error
        }
    }
}

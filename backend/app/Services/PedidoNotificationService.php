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
    /** Avisos en vivo (sonido/campana) para el personal, según el pedido recién creado. */
    private static function emitirEventosNuevoPedido(Pedido $pedido, string $title, string $body): void
    {
        EventoService::emitir(
            'pedido_nuevo',
            EventoService::rolesCon('pedidos.ver_tablero'),
            $title,
            $body,
            '/staff/pedidos',
            ['pedido_id' => $pedido->id, 'folio' => $pedido->folio],
            null,
            false // notifyNewOrder ya envía este push
        );

        if ($pedido->metodo_pago === 'transferencia') {
            EventoService::emitir(
                'pago_pendiente',
                EventoService::rolesCon('pedidos.validar_spei'),
                'Pago por validar #' . ($pedido->folio ?? $pedido->id),
                $pedido->comprobante_path
                    ? 'Transferencia con comprobante por revisar.'
                    : 'Pago por transferencia: contactar al cliente para completar.',
                '/staff/pedidos',
                ['pedido_id' => $pedido->id]
            );
        }

        if (in_array($pedido->estado, KdsService::ESTADOS_PEDIDO_VISIBLES, true)) {
            self::emitirComandas($pedido);
        }
    }

    /** Un aviso por estación (cocina/barra/barra2) que tenga ítems en el pedido. */
    private static function emitirComandas(Pedido $pedido): void
    {
        $estaciones = $pedido->itemsRelation()->whereNotNull('estacion')->distinct()->pluck('estacion');
        foreach ($estaciones as $estacion) {
            EventoService::emitir(
                'comanda',
                EventoService::rolesCon('kds.' . $estacion, true),
                'Comanda nueva #' . ($pedido->folio ?? $pedido->id),
                'Nuevos ítems para ' . $estacion . '.',
                '/' . $estacion,
                ['pedido_id' => $pedido->id, 'estacion' => $estacion]
            );
        }
    }

    public static function notifyNewOrder(Pedido $pedido): void
    {
        $tipoLabel = match ($pedido->tipo_entrega) {
            'domicilio' => 'A domicilio',
            'mesa' => 'En mesa',
            default => 'Para recoger',
        };
        $title = 'Nuevo Pedido #' . ($pedido->folio ?? $pedido->id);
        $body = sprintf('%s · Total: $%s MXN', $tipoLabel, number_format((float) $pedido->total, 2));

        self::emitirEventosNuevoPedido($pedido, $title, $body);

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
        $folio = $pedido->folio ?? $pedido->id;
        if ($pedido->estado === 'listo') {
            EventoService::emitir(
                'pedido_listo',
                EventoService::rolesCon('pedidos.ver_tablero'),
                'Pedido listo #' . $folio,
                'Listo para entregar o enviar.',
                '/staff/pedidos',
                ['pedido_id' => $pedido->id]
            );
        } elseif ($pedido->estado === 'confirmado') {
            self::emitirComandas($pedido);
        }
        if ($pedido->user_id) {
            EventoService::emitir(
                'pedido_estado',
                [],
                'Pedido #' . $folio,
                'Tu pedido cambió a: ' . str_replace('_', ' ', (string) $pedido->estado),
                '/pedido/' . $pedido->folio,
                ['pedido_id' => $pedido->id, 'estado' => $pedido->estado],
                $pedido->user_id,
                false // el cliente ya recibe su push más abajo
            );
        }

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

<?php

namespace App\Services;

use App\Http\Controllers\PushNotificationController;
use App\Models\Factura;
use App\Models\FacturaStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Cambio de estado de una factura: registro en bitácora, correo y push al cliente.
 * Lo usan el panel de admin y la acción "marcar enviada" de oficina.
 */
class FacturaStatusService
{
    public const ESTADOS = ['recibida', 'en_proceso', 'enviada_contadores', 'completada', 'rechazada'];

    /** Estados desde los que oficina puede marcar la factura como enviada a contadores. */
    public const ORIGEN_ENVIADA = ['recibida', 'en_proceso'];

    private const LABELS_CORREO = [
        'recibida' => 'Recibida',
        'en_proceso' => 'En Proceso',
        'enviada_contadores' => 'Enviada a Contadores',
        'completada' => 'Completada',
        'rechazada' => 'Rechazada',
    ];

    private const LABELS_PUSH = [
        'recibida' => 'Recibida',
        'en_proceso' => 'En proceso',
        'enviada_contadores' => 'Con contadores',
        'completada' => 'Completada',
        'rechazada' => 'Rechazada',
    ];

    public static function cambiar(Factura $factura, string $nuevo, ?User $user, ?string $nota = null): Factura
    {
        $anterior = $factura->estado;
        $factura->update(['estado' => $nuevo]);

        FacturaStatusLog::create([
            'factura_id' => $factura->id,
            'user_id' => $user?->id,
            'from_status' => $anterior,
            'to_status' => $nuevo,
            'nota' => $nota,
        ]);

        if ($anterior !== $nuevo) {
            if ($factura->email) {
                self::correo($factura);
            }

            if ($factura->user_id) {
                PushNotificationController::sendToUser(
                    $factura->user_id,
                    'Actualización de tu factura',
                    'Tu solicitud F-'.str_pad($factura->id, 4, '0', STR_PAD_LEFT).' está ahora: '.(self::LABELS_PUSH[$nuevo] ?? $nuevo)
                );
            }
        }

        return $factura;
    }

    private static function correo(Factura $factura): void
    {
        $label = self::LABELS_CORREO[$factura->estado] ?? $factura->estado;

        try {
            Mail::raw(
                "Hola {$factura->razon_social},\n\n".
                'Tu solicitud de facturación (Folio F-'.str_pad($factura->id, 4, '0', STR_PAD_LEFT).') '.
                "ha sido actualizada al estado: {$label}.\n\n".
                "Si tienes dudas, contáctanos al 282-825-32-43.\n\n".
                '— POP Perote',
                function ($message) use ($factura) {
                    $message->to($factura->email)
                        ->subject('Actualización de tu solicitud de factura - POP Perote');
                }
            );
        } catch (\Exception $e) {
            \Log::warning('Failed to send factura notification: '.$e->getMessage());
        }
    }
}

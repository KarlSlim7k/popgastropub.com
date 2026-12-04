<?php

namespace App\Services;

use Carbon\Carbon;

class RestaurantScheduleService
{
    public static function statusNow(): array
    {
        $now = Carbon::now('America/Mexico_City');
        $dayOfWeek = $now->dayOfWeek; // 0 = Sunday, 1 = Monday, ..., 6 = Saturday
        $currentTime = $now->format('H:i');

        $config = PedidoConfigService::getGroup();
        $horarios = $config['horarios'] ?? [];
        $recepcionActiva = filter_var($config['recepcion_activa'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $mensajePausa = $config['mensaje_pausa'] ?? 'Pedidos temporalmente pausados.';

        $horarioHoy = null;
        foreach ($horarios as $h) {
            if ((int)($h['day_of_week'] ?? -1) === (int)$dayOfWeek) {
                $horarioHoy = $h;
                break;
            }
        }

        $abiertoAhora = false;
        $mensajeEstado = '';

        if (!$horarioHoy || empty($horarioHoy['abierto']) || $horarioHoy['abierto'] === 'false' || $horarioHoy['abierto'] === false) {
            $abiertoAhora = false;
            $nombreDia = $horarioHoy['nombre'] ?? 'hoy';
            $mensajeEstado = "El restaurante está cerrado {$nombreDia}.";
        } else {
            $apertura = $horarioHoy['apertura'] ?? '14:00';
            $cierre = $horarioHoy['cierre'] ?? '21:30';

            if ($currentTime >= $apertura && $currentTime <= $cierre) {
                $abiertoAhora = true;
                $mensajeEstado = "Abierto ahora. Horario de hoy: {$apertura} - {$cierre}";
            } elseif ($currentTime < $apertura) {
                $abiertoAhora = false;
                $mensajeEstado = "Cerrado. Abrimos hoy a las {$apertura}.";
            } else {
                $abiertoAhora = false;
                $mensajeEstado = "Cerrado por hoy. El horario fue de {$apertura} a {$cierre}.";
            }
        }

        $disponibleParaPedir = $abiertoAhora && $recepcionActiva;
        if ($abiertoAhora && !$recepcionActiva) {
            $mensajeEstado = $mensajePausa;
        }

        return [
            'abierto_ahora' => $abiertoAhora,
            'recepcion_activa' => $recepcionActiva,
            'disponible_para_pedir' => $disponibleParaPedir,
            'mensaje_estado' => $mensajeEstado,
            'horario_hoy' => $horarioHoy,
            'horarios' => $horarios,
        ];
    }

    public static function validateForDateTime(Carbon $dt): ?string
    {
        $dayOfWeek = $dt->dayOfWeek;
        $timeStr = $dt->format('H:i');

        $config = PedidoConfigService::getGroup();
        $horarios = $config['horarios'] ?? [];

        $horarioDia = null;
        foreach ($horarios as $h) {
            if ((int)($h['day_of_week'] ?? -1) === (int)$dayOfWeek) {
                $horarioDia = $h;
                break;
            }
        }

        if ((int)$dayOfWeek === 2) { // Tuesday is closed
            return 'El restaurante está cerrado los martes.';
        }

        if (!$horarioDia || empty($horarioDia['abierto']) || $horarioDia['abierto'] === 'false' || $horarioDia['abierto'] === false) {
            $nombreDia = $horarioDia['nombre'] ?? 'este día';
            return "El restaurante está cerrado {$nombreDia}.";
        }

        $apertura = $horarioDia['apertura'] ?? '14:00';
        $cierre = $horarioDia['cierre'] ?? '21:30';

        if ($timeStr < $apertura || $timeStr > $cierre) {
            return "Horario no disponible. Operamos de {$apertura} a {$cierre}.";
        }

        return null;
    }
}

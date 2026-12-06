<?php

namespace App\Listeners;

use App\Events\PedidoCobrado;
use App\Services\PedidoConfigService;
use App\Services\PuntosService;
use Illuminate\Support\Facades\Log;

/**
 * Con la bandera cobro_oficina, los puntos del cliente se acreditan al cobrar
 * (antes, al entregar). asignarPuntosPorPedido es idempotente.
 */
class AcreditarPuntosAlCobrar
{
    public function handle(PedidoCobrado $evento): void
    {
        if (! PedidoConfigService::cobroOficinaActivo()) {
            return;
        }

        try {
            app(PuntosService::class)->asignarPuntosPorPedido($evento->pedido);
        } catch (\Throwable $e) {
            // El cobro ya quedó guardado; los puntos se pueden reintentar sin duplicarse.
            Log::error('No se pudieron acreditar los puntos al cobrar', [
                'pedido_id' => $evento->pedido->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

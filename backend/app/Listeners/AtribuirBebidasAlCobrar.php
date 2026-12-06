<?php

namespace App\Listeners;

use App\Events\PedidoCobrado;
use App\Services\AtribucionBebidaService;
use Illuminate\Support\Facades\Log;

/** F6: al cobrar, las bebidas del pedido pasan al ranking como ventas pendientes. */
class AtribuirBebidasAlCobrar
{
    public function handle(PedidoCobrado $evento): void
    {
        try {
            app(AtribucionBebidaService::class)->atribuir($evento->pedido);
        } catch (\Throwable $e) {
            // El cobro ya quedó guardado; la atribución es idempotente y se puede reintentar.
            Log::error('No se pudieron atribuir las bebidas al cobrar', [
                'pedido_id' => $evento->pedido->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

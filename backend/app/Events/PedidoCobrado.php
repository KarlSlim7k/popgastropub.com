<?php

namespace App\Events;

use App\Models\Pedido;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se emite una sola vez cuando el saldo de un pedido llega a 0 (después del commit).
 * En F6 alimentará la atribución de bebidas al ranking.
 */
class PedidoCobrado
{
    use Dispatchable;

    public function __construct(public readonly Pedido $pedido) {}
}

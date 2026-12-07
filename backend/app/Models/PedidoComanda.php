<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoComanda extends Model
{
    protected $table = 'pedido_comandas';

    protected $fillable = ['pedido_id', 'estacion', 'ronda', 'impresa_at', 'impresiones'];

    protected $casts = [
        'ronda' => 'integer',
        'impresiones' => 'integer',
        'impresa_at' => 'datetime',
    ];
}

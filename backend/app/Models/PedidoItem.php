<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PedidoItem extends Model
{
    use HasFactory;

    protected $table = 'pedido_items';

    protected $fillable = [
        'pedido_id',
        'producto_id',
        'nombre_snapshot',
        'categoria_snapshot',
        'cantidad',
        'precio_base',
        'precio_opciones',
        'precio_unitario',
        'subtotal',
        'opciones_seleccionadas',
        'notas_item',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'precio_base' => 'decimal:2',
        'precio_opciones' => 'decimal:2',
        'precio_unitario' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'opciones_seleccionadas' => 'array',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }
}

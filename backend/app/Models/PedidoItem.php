<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Services\PedidoVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PedidoItem extends Model
{
    use HasFactory;

    protected $table = 'pedido_items';

    /** barra = Barra 1 (mixología, Bar Stars); barra2 = Barra 2 (bebidas calientes). */
    public const ESTACIONES = ['cocina', 'barra', 'barra2'];

    public const ESTADOS_KDS = ['pendiente', 'preparando', 'listo'];

    /** H10: cambiar un ítem toca el pedido y avisa al polling del POS y del KDS. */
    protected $touches = ['pedido'];

    protected static function booted(): void
    {
        // touch() no dispara "updated" si updated_at no cambió en el mismo segundo.
        $bump = fn () => DB::afterCommit(fn () => PedidoVersion::bump());

        static::saved($bump);
        static::deleted($bump);
    }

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
        'estacion',
        'estado',
        'listo_at',
        'mesero_id',
        'ronda',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'precio_base' => 'decimal:2',
        'precio_opciones' => 'decimal:2',
        'precio_unitario' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'opciones_seleccionadas' => 'array',
        'listo_at' => 'datetime',
        'ronda' => 'integer',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function mesero()
    {
        return $this->belongsTo(Mesero::class);
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }
}

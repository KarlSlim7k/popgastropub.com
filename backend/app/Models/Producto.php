<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class Producto extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public const BEVERAGE_CATEGORIES = [
        'BEBIDAS.',
        'MIXOLOGIA',
        'Bebidas',
        'Mixología',
        'Coctelería',
        'MENÚ DEL BAR',
    ];

    protected $fillable = [
        'nombre',
        'descripcion',
        'precio',
        'costo',
        'categoria',
        'bar_type',
        'ranking_points',
        'imagen',
        'disponible',
        'orden_en_linea',
        'orden_categoria',
        'grupos_opciones',
        'tiempo_preparacion_min',
        'destacado',
        'stock',
        'status',
        'pedidos_count',
        'rating',
        'alergenos',
        'tiene_promo',
        'precio_promo',
    ];

    protected $casts = [
        'precio' => 'decimal:2',
        'costo' => 'decimal:2',
        'precio_promo' => 'decimal:2',
        'rating' => 'decimal:1',
        'disponible' => 'boolean',
        'orden_en_linea' => 'boolean',
        'orden_categoria' => 'integer',
        'grupos_opciones' => 'array',
        'tiempo_preparacion_min' => 'integer',
        'destacado' => 'boolean',
        'tiene_promo' => 'boolean',
        'alergenos' => 'array',
        'ranking_points' => 'integer',
    ];

    public function scopeBeverages($query)
    {
        return $query->whereIn('categoria', self::BEVERAGE_CATEGORIES);
    }

    public function scopeOnlineOrderable($query)
    {
        return $query->where('disponible', true)
                     ->where('orden_en_linea', true)
                     ->where('categoria', '!=', 'JUEGOS');
    }
}

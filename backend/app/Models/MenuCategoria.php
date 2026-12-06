<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class MenuCategoria extends Model
{
    use HasFactory;

    public const CACHE_BAR_STARS = 'menu_categorias.bar_stars';

    protected $table = 'menu_categorias';

    protected static function booted(): void
    {
        $olvidar = fn () => Cache::forget(self::CACHE_BAR_STARS);

        static::saved($olvidar);
        static::deleted($olvidar);
    }

    protected $fillable = [
        'nombre',
        'slug',
        'emoji',
        'descripcion',
        'orden',
        'activa',
        'visible_en_linea',
        'es_bebida_bar_stars',
        'estacion',
    ];

    protected $casts = [
        'orden' => 'integer',
        'activa' => 'boolean',
        'visible_en_linea' => 'boolean',
        'es_bebida_bar_stars' => 'boolean',
    ];

    public function productos()
    {
        return $this->hasMany(Producto::class, 'categoria', 'nombre');
    }
}

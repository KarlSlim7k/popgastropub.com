<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MenuCategoria extends Model
{
    use HasFactory;

    protected $table = 'menu_categorias';

    protected $fillable = [
        'nombre',
        'slug',
        'emoji',
        'descripcion',
        'orden',
        'activa',
        'visible_en_linea',
        'es_bebida_bar_stars',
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

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evento extends Model
{
    protected $table = 'eventos_sistema';

    public $timestamps = false;

    protected $fillable = ['tipo', 'roles', 'user_id', 'titulo', 'cuerpo', 'url', 'data', 'created_at'];

    protected $casts = [
        'roles' => 'array',
        'data' => 'array',
        'created_at' => 'datetime',
    ];
}

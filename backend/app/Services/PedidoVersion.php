<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Marca en cache de "algo cambió en los pedidos". Permite que el tablero POS
 * consulte cada pocos segundos sin leer las tablas de pedidos si nada cambió.
 */
class PedidoVersion
{
    private const KEY = 'pedidos:version';

    public static function current(): string
    {
        $token = Cache::rememberForever(self::KEY, fn () => Str::random(12));

        // El día forma parte de la marca porque "historial de hoy" cambia a medianoche.
        return $token . '-' . now('America/Mexico_City')->format('Ymd');
    }

    public static function bump(): void
    {
        Cache::forever(self::KEY, Str::random(12));
    }
}

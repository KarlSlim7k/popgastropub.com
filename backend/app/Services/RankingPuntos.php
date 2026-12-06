<?php

namespace App\Services;

use App\Models\Mesero;

/** Cálculo único de puntos de Bar Stars: lo usan la captura manual y la atribución por pedido. */
class RankingPuntos
{
    public static function multiplicador(Mesero $mesero): float
    {
        return (float) ($mesero->point_multiplier ?? 1.0);
    }

    public static function calcular(int $puntosPorUnidad, int $cantidad, float $multiplicador): int
    {
        return (int) round($puntosPorUnidad * $cantidad * $multiplicador);
    }
}

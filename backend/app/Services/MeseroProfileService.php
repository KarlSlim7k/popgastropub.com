<?php

namespace App\Services;

use App\Models\Mesero;
use App\Models\User;

class MeseroProfileService
{
    /**
     * Garantiza la fila de meseros del usuario. No modifica una existente.
     */
    public static function ensure(User $user): Mesero
    {
        $activo = $user->status !== 'inactivo';

        return Mesero::firstOrCreate(
            ['user_id' => $user->id],
            [
                'nombre' => $user->name,
                'iniciales' => self::iniciales($user->name),
                'puntos' => 0,
                'cocktail_points' => 0,
                'premium_points' => 0,
                'pitcher_points' => 0,
                'bottle_points' => 0,
                'combo_points' => 0,
                'upsell_points' => 0,
                'rating_points' => 0,
                'total_sales' => 0,
                'orders_served' => 0,
                'avg_rating' => 5.0,
                'point_multiplier' => 1.0,
                'activo' => $activo,
                'status' => $activo ? 'activo' : 'inactivo',
            ]
        );
    }

    public static function iniciales(string $nombre): string
    {
        $partes = preg_split('/\s+/', trim($nombre), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
    }
}

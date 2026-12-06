<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M1: crea la fila de meseros a todo usuario mesero que no la tenga. Antes la
 * creaba EnsureRole en cada request. Idempotente; solo agrega.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'mesero')
            ->whereNull('deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('meseros')
                    ->whereColumn('meseros.user_id', 'users.id')
                    ->whereNull('meseros.deleted_at');
            })
            ->orderBy('id')
            ->get(['id', 'name', 'status'])
            ->each(function ($user) {
                $partes = preg_split('/\s+/', trim($user->name), -1, PREG_SPLIT_NO_EMPTY);
                $activo = $user->status !== 'inactivo';

                // El resto de columnas usa los defaults de la tabla (0 puntos, rating 5.0).
                DB::table('meseros')->insert([
                    'user_id' => $user->id,
                    'nombre' => $user->name,
                    'iniciales' => mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).mb_substr($partes[1] ?? '', 0, 1)),
                    'activo' => $activo,
                    'status' => $activo ? 'activo' : 'inactivo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // Sin reversa: las filas pueden tener puntos acumulados.
    }
};

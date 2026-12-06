<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estación del KDS fijada por producto. Corrige bebidas que viven en categorías de comida
 * (p. ej. "Productos Nuevos") y que por categoría caerían en cocina.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('productos', 'estacion')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->string('estacion', 10)->nullable()->after('bar_type');
            });
        }

        $normalizar = fn (?string $nombre) => rtrim(mb_strtolower(trim((string) $nombre)), '. ');
        $categoriasBarra = DB::table('menu_categorias')->where('estacion', 'barra')->pluck('nombre')->all();

        // Productos de categorías que no son de barra pero que también existen, con el mismo nombre,
        // en una categoría de barra: son bebidas duplicadas para destacarlas.
        $nombresBarra = DB::table('productos')->whereIn('categoria', $categoriasBarra)->pluck('nombre')
            ->map($normalizar)->flip()->all();

        $bebidas = DB::table('productos')
            ->whereNull('estacion')
            ->where(fn ($q) => $q->whereNull('categoria')->orWhereNotIn('categoria', $categoriasBarra))
            ->get(['id', 'nombre', 'bar_type'])
            ->filter(fn ($p) => ! empty($p->bar_type) || isset($nombresBarra[$normalizar($p->nombre)]))
            ->pluck('id')
            ->all();

        if ($bebidas) {
            DB::table('productos')->whereIn('id', $bebidas)->update(['estacion' => 'barra']);

            // Ítems aún en curso: que aparezcan en la pantalla correcta.
            DB::table('pedido_items')->whereIn('producto_id', $bebidas)
                ->where('estado', '!=', 'listo')
                ->update(['estacion' => 'barra']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('productos', 'estacion')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->dropColumn('estacion');
            });
        }
    }
};

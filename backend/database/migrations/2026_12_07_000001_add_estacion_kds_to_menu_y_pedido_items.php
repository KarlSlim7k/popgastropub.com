<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('menu_categorias', 'estacion')) {
            Schema::table('menu_categorias', function (Blueprint $table) {
                $table->string('estacion', 10)->default('cocina');
            });
            DB::table('menu_categorias')->where('es_bebida_bar_stars', true)->update(['estacion' => 'barra']);
        }

        Schema::table('pedido_items', function (Blueprint $table) {
            if (! Schema::hasColumn('pedido_items', 'estacion')) {
                $table->string('estacion', 10)->default('cocina');
            }
            if (! Schema::hasColumn('pedido_items', 'estado')) {
                $table->string('estado', 12)->default('pendiente'); // pendiente | preparando | listo
            }
            if (! Schema::hasColumn('pedido_items', 'listo_at')) {
                $table->timestamp('listo_at')->nullable();
            }
        });

        // Snapshot de la estación para los ítems existentes, según su categoría.
        $barra = DB::table('menu_categorias')->where('estacion', 'barra')->pluck('nombre')->all();
        if ($barra !== []) {
            DB::table('pedido_items')->whereIn('categoria_snapshot', $barra)->update(['estacion' => 'barra']);
        }
        // Los ítems de pedidos ya terminados no deben aparecer como pendientes.
        DB::table('pedido_items')->where('estado', 'pendiente')
            ->whereIn('pedido_id', DB::table('pedidos')->whereIn('estado', ['listo', 'en_camino', 'entregado', 'cancelado'])->select('id'))
            ->update(['estado' => 'listo']);

        if (! $this->tieneIndice()) {
            Schema::table('pedido_items', function (Blueprint $table) {
                $table->index(['estacion', 'estado'], 'pedido_items_estacion_estado_index');
            });
        }
    }

    public function down(): void
    {
        // Migración aditiva: no se revierte.
    }

    private function tieneIndice(): bool
    {
        foreach (Schema::getIndexes('pedido_items') as $index) {
            if ($index['name'] === 'pedido_items_estacion_estado_index') {
                return true;
            }
        }

        return false;
    }
};

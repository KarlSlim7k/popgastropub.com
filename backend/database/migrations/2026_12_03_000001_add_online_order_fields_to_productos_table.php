<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            if (!Schema::hasColumn('productos', 'orden_en_linea')) {
                $table->boolean('orden_en_linea')->default(true)->after('disponible');
            }
            if (!Schema::hasColumn('productos', 'orden_categoria')) {
                $table->integer('orden_categoria')->default(0)->after('orden_en_linea');
            }
            if (!Schema::hasColumn('productos', 'grupos_opciones')) {
                $table->json('grupos_opciones')->nullable()->after('orden_categoria');
            }
            if (!Schema::hasColumn('productos', 'tiempo_preparacion_min')) {
                $table->unsignedSmallInteger('tiempo_preparacion_min')->nullable()->after('grupos_opciones');
            }
        });

        DB::table('productos')
            ->where('categoria', 'JUEGOS')
            ->orWhereRaw("LOWER(descripcion) LIKE ?", ['%solo en local%'])
            ->orWhereRaw("LOWER(descripcion) LIKE ?", ['%solo en el local%'])
            ->orWhereRaw("LOWER(descripcion) LIKE ?", ['%solo en restaurante%'])
            ->orWhereRaw("LOWER(descripcion) LIKE ?", ['%venta solo en local%'])
            ->update(['orden_en_linea' => false]);
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('productos', 'orden_en_linea')) $columns[] = 'orden_en_linea';
            if (Schema::hasColumn('productos', 'orden_categoria')) $columns[] = 'orden_categoria';
            if (Schema::hasColumn('productos', 'grupos_opciones')) $columns[] = 'grupos_opciones';
            if (Schema::hasColumn('productos', 'tiempo_preparacion_min')) $columns[] = 'tiempo_preparacion_min';
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

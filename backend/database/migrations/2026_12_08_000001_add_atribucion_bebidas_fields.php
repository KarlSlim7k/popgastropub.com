<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M5 (F6): mesero por ítem y origen del registro de puntos, para atribuir bebidas
 * de pedidos cobrados al ranking sin duplicar (pedido_item_id único).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pedido_items', 'mesero_id')) {
            Schema::table('pedido_items', function (Blueprint $table) {
                $table->foreignId('mesero_id')->nullable()->constrained('meseros')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('mesero_points_log', 'origen')) {
            Schema::table('mesero_points_log', function (Blueprint $table) {
                $table->string('origen', 10)->default('manual');
            });
        }

        if (! Schema::hasColumn('mesero_points_log', 'pedido_item_id')) {
            Schema::table('mesero_points_log', function (Blueprint $table) {
                $table->unsignedBigInteger('pedido_item_id')->nullable();
                $table->unique('pedido_item_id', 'mesero_points_log_pedido_item_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mesero_points_log', 'pedido_item_id')) {
            Schema::table('mesero_points_log', function (Blueprint $table) {
                $table->dropUnique('mesero_points_log_pedido_item_id_unique');
                $table->dropColumn('pedido_item_id');
            });
        }

        if (Schema::hasColumn('mesero_points_log', 'origen')) {
            Schema::table('mesero_points_log', function (Blueprint $table) {
                $table->dropColumn('origen');
            });
        }

        if (Schema::hasColumn('pedido_items', 'mesero_id')) {
            Schema::table('pedido_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('mesero_id');
            });
        }
    }
};

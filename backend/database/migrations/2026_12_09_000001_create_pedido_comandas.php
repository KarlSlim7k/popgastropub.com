<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ronda de captura: 1 = pedido original; 2+ = productos agregados (comanda ADICIONAL).
        if (! Schema::hasColumn('pedido_items', 'ronda')) {
            Schema::table('pedido_items', function (Blueprint $table) {
                $table->unsignedSmallInteger('ronda')->default(1);
            });
        }

        // Marca de impresión por pedido, estación y ronda.
        if (! Schema::hasTable('pedido_comandas')) {
            Schema::create('pedido_comandas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
                $table->string('estacion', 10);
                $table->unsignedSmallInteger('ronda');
                $table->timestamp('impresa_at')->nullable();
                $table->unsignedSmallInteger('impresiones')->default(0);
                $table->timestamps();
                $table->unique(['pedido_id', 'estacion', 'ronda']);
            });
        }
    }

    public function down(): void
    {
        // Migración aditiva: no se revierte.
    }
};

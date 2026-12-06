<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pagos')) {
            Schema::create('pagos', function (Blueprint $table) {
                $table->id();
                // restrict: un pedido con pagos no se puede borrar (solo archivar).
                $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
                $table->string('metodo', 20); // efectivo | transferencia | terminal
                $table->decimal('monto', 10, 2);
                $table->decimal('recibido', 10, 2)->nullable();
                $table->decimal('cambio', 10, 2)->nullable();
                $table->string('referencia', 100)->nullable();
                $table->string('idempotency_key', 64)->unique();
                $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('anulado_at')->nullable();
                $table->foreignId('anulado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['pedido_id', 'anulado_at']);
            });
        }

        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasColumn('pedidos', 'cobrado_at')) {
                $table->timestamp('cobrado_at')->nullable();
            }
            if (! Schema::hasColumn('pedidos', 'cobrado_por_user_id')) {
                $table->foreignId('cobrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        // Migración aditiva: no se borran datos al revertir.
    }
};

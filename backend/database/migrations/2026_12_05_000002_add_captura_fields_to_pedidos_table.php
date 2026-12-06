<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasColumn('pedidos', 'canal_origen')) {
                $table->string('canal_origen', 20)->default('web');
            }
            if (! Schema::hasColumn('pedidos', 'mesa_id')) {
                $table->foreignId('mesa_id')->nullable()->constrained('mesas')->nullOnDelete();
            }
            if (! Schema::hasColumn('pedidos', 'capturado_por_user_id')) {
                $table->foreignId('capturado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('pedidos', 'mesero_id')) {
                $table->foreignId('mesero_id')->nullable()->constrained('meseros')->nullOnDelete();
            }
            if (! Schema::hasColumn('pedidos', 'idempotency_key')) {
                $table->string('idempotency_key', 64)->nullable();
            }
        });

        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasIndex('pedidos', 'pedidos_idempotency_key_unique')) {
                $table->unique('idempotency_key', 'pedidos_idempotency_key_unique');
            }
            if (! Schema::hasIndex('pedidos', 'pedidos_canal_origen_created_at_index')) {
                $table->index(['canal_origen', 'created_at'], 'pedidos_canal_origen_created_at_index');
            }
            if (! Schema::hasIndex('pedidos', 'pedidos_estado_archivado_at_index')) {
                $table->index(['estado', 'archivado_at'], 'pedidos_estado_archivado_at_index');
            }
        });
    }

    public function down(): void
    {
        // Migración aditiva: no se borran datos al revertir.
    }
};

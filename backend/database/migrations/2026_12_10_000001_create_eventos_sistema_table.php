<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eventos_sistema', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 40);
            // Roles destinatarios (lista) y/o un usuario concreto (p. ej. el cliente dueño del pedido).
            $table->json('roles')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('titulo');
            $table->string('cuerpo')->nullable();
            $table->string('url')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_sistema');
    }
};

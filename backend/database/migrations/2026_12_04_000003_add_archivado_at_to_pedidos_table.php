<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pedidos', 'archivado_at')) {
            Schema::table('pedidos', function (Blueprint $table) {
                $table->timestamp('archivado_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropIndex(['archivado_at']);
            $table->dropColumn('archivado_at');
        });
    }
};

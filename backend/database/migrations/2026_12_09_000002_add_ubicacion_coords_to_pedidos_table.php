<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasColumn('pedidos', 'ubicacion_lat')) {
                $table->decimal('ubicacion_lat', 10, 7)->nullable()->after('direccion_referencias');
            }
            if (! Schema::hasColumn('pedidos', 'ubicacion_lng')) {
                $table->decimal('ubicacion_lng', 10, 7)->nullable()->after('ubicacion_lat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $drops = array_values(array_filter(
                ['ubicacion_lat', 'ubicacion_lng'],
                fn (string $col) => Schema::hasColumn('pedidos', $col)
            ));
            if ($drops !== []) {
                $table->dropColumn($drops);
            }
        });
    }
};

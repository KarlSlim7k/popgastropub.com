<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasColumn('pedidos', 'repartidor_id')) {
                $table->foreignId('repartidor_id')
                    ->nullable()
                    ->after('mesero_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('pedidos', 'repartidor_lat')) {
                $table->decimal('repartidor_lat', 10, 7)->nullable()->after('ubicacion_lng');
            }
            if (! Schema::hasColumn('pedidos', 'repartidor_lng')) {
                $table->decimal('repartidor_lng', 10, 7)->nullable()->after('repartidor_lat');
            }
            if (! Schema::hasColumn('pedidos', 'repartidor_ubicacion_at')) {
                $table->timestamp('repartidor_ubicacion_at')->nullable()->after('repartidor_lng');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'expo_push_token')) {
                $table->string('expo_push_token', 255)->nullable()->after('avatar_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            if (Schema::hasColumn('pedidos', 'repartidor_id')) {
                $table->dropConstrainedForeignId('repartidor_id');
            }
            $drops = array_values(array_filter(
                ['repartidor_lat', 'repartidor_lng', 'repartidor_ubicacion_at'],
                fn (string $col) => Schema::hasColumn('pedidos', $col)
            ));
            if ($drops !== []) {
                $table->dropColumn($drops);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'expo_push_token')) {
                $table->dropColumn('expo_push_token');
            }
        });
    }
};

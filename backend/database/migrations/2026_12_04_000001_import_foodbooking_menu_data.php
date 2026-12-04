<?php

use App\Services\FoodbookingMenuImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        if (! Schema::hasTable('productos') || ! Schema::hasTable('menu_categorias')
            || ! Schema::hasColumn('productos', 'grupos_opciones')) {
            return;
        }

        (new FoodbookingMenuImporter())->import();
    }

    public function down(): void
    {
        // Carga de datos: sin reversión (evita borrar productos editados por el admin).
    }
};

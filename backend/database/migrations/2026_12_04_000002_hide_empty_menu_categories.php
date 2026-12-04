<?php

use App\Models\MenuCategoria;
use App\Models\Producto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('menu_categorias')) {
            return;
        }

        // Categorías sustituidas por el menú importado. Solo se ocultan si siguen sin productos.
        MenuCategoria::whereIn('slug', ['bebidas', 'cocteleria'])->get()
            ->reject(fn ($categoria) => Producto::where('categoria', $categoria->nombre)->exists())
            ->each(fn ($categoria) => $categoria->update(['visible_en_linea' => false]));
    }

    public function down(): void
    {
        MenuCategoria::whereIn('slug', ['bebidas', 'cocteleria'])->update(['visible_en_linea' => true]);
    }
};

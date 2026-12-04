<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('menu_categorias')) {
            Schema::create('menu_categorias', function (Blueprint $table) {
                $table->id();
                $table->string('nombre')->unique();
                $table->string('slug')->unique();
                $table->string('emoji')->nullable();
                $table->text('descripcion')->nullable();
                $table->integer('orden')->default(0);
                $table->boolean('activa')->default(true);
                $table->boolean('visible_en_linea')->default(true);
                $table->boolean('es_bebida_bar_stars')->default(false);
                $table->timestamps();
            });
        }

        $categorias = [
            ['nombre' => 'Productos Nuevos', 'slug' => 'productos-nuevos', 'emoji' => '✨', 'orden' => 1, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Sushi clásico', 'slug' => 'sushi-clasico', 'emoji' => '🍣', 'orden' => 2, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Sushi empanizado', 'slug' => 'sushi-empanizado', 'emoji' => '🍤', 'orden' => 3, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Sushi especial', 'slug' => 'sushi-especial', 'emoji' => '🔥', 'orden' => 4, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Sushi exótico', 'slug' => 'sushi-exotico', 'emoji' => '🥑', 'orden' => 5, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Japón en tu mesa', 'slug' => 'japon-en-tu-mesa', 'emoji' => '🍜', 'orden' => 6, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'ONIGIRIS.', 'slug' => 'onigiris', 'emoji' => '🍙', 'orden' => 7, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Snacks', 'slug' => 'snacks', 'emoji' => '🍟', 'orden' => 8, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'ALITAS', 'slug' => 'alitas', 'emoji' => '🍗', 'orden' => 9, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'ALITAS GOURMET', 'slug' => 'alitas-gourmet', 'emoji' => '🌶️', 'orden' => 10, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'BONELESS', 'slug' => 'boneless', 'emoji' => '🍖', 'orden' => 11, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'POSTRES.', 'slug' => 'postres', 'emoji' => '🍰', 'orden' => 12, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'BEBIDAS.', 'slug' => 'bebidas', 'emoji' => '🥤', 'orden' => 13, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
            ['nombre' => 'MIXOLOGIA', 'slug' => 'mixologia', 'emoji' => '🍹', 'orden' => 14, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
            ['nombre' => 'MENÚ DEL BAR', 'slug' => 'menu-del-bar', 'emoji' => '🍷', 'orden' => 15, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
            ['nombre' => 'CHAROLAS', 'slug' => 'charolas', 'emoji' => '🍱', 'orden' => 16, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => false],
            ['nombre' => 'JUEGOS', 'slug' => 'juegos', 'emoji' => '🎮', 'orden' => 17, 'activa' => true, 'visible_en_linea' => false, 'es_bebida_bar_stars' => false],
            ['nombre' => 'Bebidas', 'slug' => 'bebidas-alt', 'emoji' => '🧃', 'orden' => 18, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
            ['nombre' => 'Mixología', 'slug' => 'mixologia-alt', 'emoji' => '🍸', 'orden' => 19, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
            ['nombre' => 'Coctelería', 'slug' => 'cocteleria', 'emoji' => '🥂', 'orden' => 20, 'activa' => true, 'visible_en_linea' => true, 'es_bebida_bar_stars' => true],
        ];

        foreach ($categorias as $cat) {
            \App\Models\MenuCategoria::updateOrCreate(
                ['slug' => $cat['slug']],
                $cat
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_categorias');
    }
};

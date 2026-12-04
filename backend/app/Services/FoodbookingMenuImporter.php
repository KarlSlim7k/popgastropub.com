<?php

namespace App\Services;

use App\Models\MenuCategoria;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class FoodbookingMenuImporter
{
    public static function defaultPath(): string
    {
        return database_path('data/foodbooking_menu.json');
    }

    /**
     * Sincroniza categorías y productos de forma idempotente.
     * Clave de categoría: nombre (o slug). Clave de producto: (categoria, nombre).
     *
     * @return array{categorias_creadas:int,categorias_actualizadas:int,productos_creados:int,productos_actualizados:int}
     */
    public function import(?string $path = null, bool $dryRun = false): array
    {
        $path ??= self::defaultPath();
        if (! is_file($path)) {
            throw new RuntimeException("No existe el dataset: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['categorias'], $data['productos'])) {
            throw new RuntimeException('Dataset inválido.');
        }

        $stats = [
            'categorias_creadas' => 0,
            'categorias_actualizadas' => 0,
            'productos_creados' => 0,
            'productos_actualizados' => 0,
        ];

        DB::beginTransaction();
        try {
            foreach ($data['categorias'] as $cat) {
                $existing = MenuCategoria::where('nombre', $cat['nombre'])
                    ->orWhere('slug', $cat['slug'])
                    ->first();

                $attrs = [
                    'nombre' => $cat['nombre'],
                    'slug' => $existing?->slug ?? $cat['slug'],
                    'emoji' => $cat['emoji'] ?? $existing?->emoji,
                    'descripcion' => $cat['descripcion'] ?? $existing?->descripcion,
                    'orden' => (int) $cat['orden'],
                    'activa' => (bool) $cat['activa'],
                    'visible_en_linea' => (bool) $cat['visible_en_linea'],
                    'es_bebida_bar_stars' => (bool) $cat['es_bebida_bar_stars'],
                ];

                if ($existing) {
                    $existing->update($attrs);
                    $stats['categorias_actualizadas']++;
                } else {
                    $attrs['slug'] = $attrs['slug'] ?: Str::slug($cat['nombre']);
                    MenuCategoria::create($attrs);
                    $stats['categorias_creadas']++;
                }
            }

            foreach ($data['productos'] as $p) {
                $grupos = PedidoPricingService::normalizeOptionGroups($p['grupos_opciones'] ?? []);

                $producto = Producto::withTrashed()
                    ->where('categoria', $p['categoria'])
                    ->where('nombre', $p['nombre'])
                    ->first();

                $attrs = [
                    'nombre' => $p['nombre'],
                    'categoria' => $p['categoria'],
                    'descripcion' => $p['descripcion'] ?? null,
                    'precio' => $p['precio'],
                    'tiene_promo' => (bool) ($p['tiene_promo'] ?? false),
                    'precio_promo' => $p['precio_promo'] ?? null,
                    'orden_categoria' => (int) $p['orden_categoria'],
                    'disponible' => (bool) $p['disponible'],
                    'orden_en_linea' => (bool) $p['orden_en_linea'],
                    'grupos_opciones' => $grupos,
                ];
                if (! empty($p['imagen'])) {
                    $attrs['imagen'] = $p['imagen'];
                }

                if ($producto) {
                    if ($producto->trashed()) {
                        $producto->restore();
                    }
                    $producto->update($attrs);
                    $stats['productos_actualizados']++;
                } else {
                    Producto::create($attrs);
                    $stats['productos_creados']++;
                }
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $stats;
    }
}

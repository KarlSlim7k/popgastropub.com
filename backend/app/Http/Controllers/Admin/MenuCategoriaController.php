<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuCategoria;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MenuCategoriaController extends Controller
{
    public function index()
    {
        return response()->json(
            MenuCategoria::orderBy('orden')->orderBy('id')->get()->map(fn ($c) => $this->serialize($c))
        );
    }

    public function store(Request $request)
    {
        $nombre = trim((string) ($request->input('nombre') ?? $request->input('name') ?? ''));
        $request->merge(['nombre' => $nombre]);

        $validated = $request->validate([
            'nombre' => 'required|string|max:100|unique:menu_categorias,nombre',
            'emoji' => 'nullable|string|max:40',
            'descripcion' => 'nullable|string',
            'orden' => 'nullable|integer',
            'activa' => 'nullable|boolean',
            'visible_en_linea' => 'nullable|boolean',
            'es_bebida_bar_stars' => 'nullable|boolean',
            'estacion' => 'nullable|in:cocina,barra,barra2',
        ]);

        $category = MenuCategoria::create([
            'nombre' => $validated['nombre'],
            'slug' => Str::slug($validated['nombre']) ?: ('cat-' . Str::random(6)),
            'emoji' => $validated['emoji'] ?? 'restaurant',
            'descripcion' => $validated['descripcion'] ?? null,
            'orden' => $validated['orden'] ?? $request->input('sort_order', (int) MenuCategoria::max('orden') + 1),
            'activa' => $request->has('activa') ? $request->boolean('activa') : true,
            'visible_en_linea' => $request->has('visible_en_linea')
                ? $request->boolean('visible_en_linea')
                : ($request->has('visible_online') ? $request->boolean('visible_online') : true),
            'es_bebida_bar_stars' => $request->has('es_bebida_bar_stars')
                ? $request->boolean('es_bebida_bar_stars')
                : ($request->has('is_bar_stars') ? $request->boolean('is_bar_stars') : false),
            'estacion' => $validated['estacion'] ?? 'cocina',
        ]);

        return response()->json($this->serialize($category), 201);
    }

    public function show(MenuCategoria $menuCategoria)
    {
        return response()->json($this->serialize($menuCategoria));
    }

    public function update(Request $request, MenuCategoria $menuCategoria)
    {
        $nombre = trim((string) ($request->input('nombre') ?? $request->input('name') ?? $menuCategoria->nombre));
        $request->merge(['nombre' => $nombre]);

        $validated = $request->validate([
            'nombre' => 'required|string|max:100|unique:menu_categorias,nombre,' . $menuCategoria->id,
            'emoji' => 'nullable|string|max:40',
            'descripcion' => 'nullable|string',
            'orden' => 'nullable|integer',
            'activa' => 'nullable|boolean',
            'visible_en_linea' => 'nullable|boolean',
            'es_bebida_bar_stars' => 'nullable|boolean',
            'estacion' => 'nullable|in:cocina,barra,barra2',
        ]);

        $menuCategoria->update([
            'nombre' => $validated['nombre'],
            'slug' => Str::slug($validated['nombre']) ?: $menuCategoria->slug,
            'emoji' => $validated['emoji'] ?? $menuCategoria->emoji,
            'descripcion' => $validated['descripcion'] ?? $menuCategoria->descripcion,
            'orden' => $validated['orden'] ?? $request->input('sort_order', $menuCategoria->orden),
            'activa' => $request->has('activa') ? $request->boolean('activa') : $menuCategoria->activa,
            'visible_en_linea' => $request->has('visible_en_linea')
                ? $request->boolean('visible_en_linea')
                : ($request->has('visible_online') ? $request->boolean('visible_online') : $menuCategoria->visible_en_linea),
            'es_bebida_bar_stars' => $request->has('es_bebida_bar_stars')
                ? $request->boolean('es_bebida_bar_stars')
                : ($request->has('is_bar_stars') ? $request->boolean('is_bar_stars') : $menuCategoria->es_bebida_bar_stars),
            'estacion' => $validated['estacion'] ?? $menuCategoria->estacion ?? 'cocina',
        ]);

        return response()->json($this->serialize($menuCategoria->fresh()));
    }

    public function destroy(MenuCategoria $menuCategoria)
    {
        $menuCategoria->delete();

        return response()->json(['message' => 'Categoría eliminada con éxito.']);
    }

    public function reorder(Request $request)
    {
        if ($request->has('ids') && is_array($request->input('ids'))) {
            foreach (array_values($request->input('ids')) as $index => $id) {
                MenuCategoria::where('id', (int) $id)->update(['orden' => $index + 1]);
            }

            return response()->json(['message' => 'Categorías reordenadas correctamente.']);
        }

        $validated = $request->validate([
            'orden' => 'required|array',
            'orden.*.id' => 'required|exists:menu_categorias,id',
            'orden.*.orden' => 'required|integer',
        ]);

        foreach ($validated['orden'] as $item) {
            MenuCategoria::where('id', $item['id'])->update(['orden' => $item['orden']]);
        }

        return response()->json(['message' => 'Categorías reordenadas correctamente.']);
    }

    private function serialize(MenuCategoria $c): array
    {
        return [
            'id' => $c->id,
            'nombre' => $c->nombre,
            'name' => $c->nombre,
            'slug' => $c->slug,
            'emoji' => $c->emoji,
            'descripcion' => $c->descripcion,
            'orden' => $c->orden,
            'sort_order' => $c->orden,
            'activa' => (bool) $c->activa,
            'visible_en_linea' => (bool) $c->visible_en_linea,
            'visible_online' => (bool) $c->visible_en_linea,
            'es_bebida_bar_stars' => (bool) $c->es_bebida_bar_stars,
            'is_bar_stars' => (bool) $c->es_bebida_bar_stars,
            'estacion' => $c->estacion ?? 'cocina',
        ];
    }
}

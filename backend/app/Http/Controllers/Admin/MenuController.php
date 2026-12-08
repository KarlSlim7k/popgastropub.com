<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DrinkType;
use App\Models\MenuCategoria;
use App\Models\Producto;
use App\Services\PedidoPricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MenuController extends Controller
{
    private function getValidBarTypes(): string
    {
        return DrinkType::active()->pluck('slug')->implode(',');
    }

    private function isBarStarsCategory(?string $categoryName): bool
    {
        if (! $categoryName) {
            return false;
        }
        $cat = MenuCategoria::where('nombre', $categoryName)->first();
        if ($cat) {
            return (bool) $cat->es_bebida_bar_stars;
        }

        return in_array($categoryName, Producto::BEVERAGE_CATEGORIES, true);
    }

    public function index(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 50), 200);
        $query = $request->input('scope') === 'all'
            ? Producto::query()
            : Producto::beverages();

        $query->orderBy('categoria')
            ->orderBy('orden_categoria')
            ->orderBy('nombre');

        if ($request->input('categoria')) {
            $query->where('categoria', $request->input('categoria'));
        }
        if ($request->input('search')) {
            $query->where('nombre', 'like', '%' . $request->input('search') . '%');
        }

        if ($request->boolean('all')) {
            return response()->json($query->get()->map(fn ($p) => $this->toFrontend($p)));
        }

        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->map(fn ($p) => $this->toFrontend($p)),
            'meta' => ['current_page' => $paginated->currentPage(), 'last_page' => $paginated->lastPage(), 'total' => $paginated->total()],
        ]);
    }

    public function store(Request $request)
    {
        $validTypes = $this->getValidBarTypes();

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'required|string|max:100',
            'bar_type' => $validTypes !== '' ? 'nullable|string|in:' . $validTypes : 'nullable|string|max:100',
            'ranking_points' => 'nullable|integer|min:0',
            'kitchenStation' => 'nullable|string|in:cocina,barra,barra2',
            'price' => 'required|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'stock' => 'nullable|integer|min:0|max:1000',
            'status' => 'nullable|string|in:available,low,out',
            'active' => 'nullable|boolean',
            'featured' => 'nullable|boolean',
            'onlineOrderable' => 'nullable|boolean',
            'categoryOrder' => 'nullable|integer|min:0',
            'prepTimeMinutes' => 'nullable|integer|min:1|max:180',
            'optionGroups' => 'nullable|array',
            'grupos_opciones' => 'nullable|array',
            'image' => 'nullable|string|max:500',
            'allergens' => 'nullable|array',
            'allergens.*' => 'string|max:100',
            'hasPromo' => 'nullable|boolean',
            'promoPrice' => 'nullable|required_if:hasPromo,true|numeric|min:0',
        ]);

        $categoryName = trim((string) $request->input('category'));
        if ($categoryName !== '') {
            MenuCategoria::firstOrCreate(
                ['nombre' => $categoryName],
                [
                    'slug' => Str::slug($categoryName) ?: ('cat-' . Str::random(6)),
                    'emoji' => null,
                    'orden' => (int) MenuCategoria::max('orden') + 1,
                    'activa' => true,
                    'visible_en_linea' => $categoryName !== 'JUEGOS',
                    'es_bebida_bar_stars' => in_array($categoryName, Producto::BEVERAGE_CATEGORIES, true),
                ]
            );
        }

        $data = $this->fromFrontend($request);
        if (! $this->isBarStarsCategory($data['categoria'] ?? $categoryName)) {
            $data['bar_type'] = null;
            $data['ranking_points'] = 0;
        }

        $producto = Producto::create($data);

        return response()->json($this->toFrontend($producto), 201);
    }

    public function show($id)
    {
        return response()->json($this->toFrontend(Producto::findOrFail($id)));
    }

    public function update(Request $request, $id)
    {
        $validTypes = $this->getValidBarTypes();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'sometimes|string|max:100',
            'bar_type' => $validTypes !== '' ? 'nullable|string|in:' . $validTypes : 'nullable|string|max:100',
            'ranking_points' => 'nullable|integer|min:0',
            'kitchenStation' => 'nullable|string|in:cocina,barra,barra2',
            'price' => 'sometimes|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'stock' => 'nullable|integer|min:0|max:1000',
            'status' => 'nullable|string|in:available,low,out',
            'active' => 'nullable|boolean',
            'featured' => 'nullable|boolean',
            'onlineOrderable' => 'nullable|boolean',
            'categoryOrder' => 'nullable|integer|min:0',
            'prepTimeMinutes' => 'nullable|integer|min:1|max:180',
            'optionGroups' => 'nullable|array',
            'grupos_opciones' => 'nullable|array',
            'image' => 'nullable|string|max:500',
            'allergens' => 'nullable|array',
            'allergens.*' => 'string|max:100',
            'hasPromo' => 'nullable|boolean',
            'promoPrice' => 'nullable|required_if:hasPromo,true|numeric|min:0',
        ]);

        $producto = Producto::findOrFail($id);
        $data = $this->fromFrontend($request);

        $targetCategory = $data['categoria'] ?? $producto->categoria;
        if (! $this->isBarStarsCategory($targetCategory)) {
            $data['bar_type'] = null;
            $data['ranking_points'] = 0;
        }

        $producto->update($data);

        return response()->json($this->toFrontend($producto->fresh()));
    }

    public function destroy($id)
    {
        Producto::findOrFail($id)->delete();

        return response()->json(['message' => 'Producto eliminado']);
    }

    private function toFrontend(Producto $p): array
    {
        $groups = PedidoPricingService::normalizeOptionGroups($p->grupos_opciones ?? []);

        return [
            'id' => $p->id,
            'name' => $p->nombre,
            'description' => $p->descripcion ?? '',
            'category' => $p->categoria,
            'bar_type' => $p->bar_type,
            'ranking_points' => $p->ranking_points ?? 0,
            'kitchenStation' => $p->estacion,
            'price' => (float) $p->precio,
            'cost' => (float) $p->costo,
            'stock' => $p->stock,
            'status' => $p->status,
            'active' => $p->disponible,
            'featured' => $p->destacado,
            'onlineOrderable' => (bool) ($p->orden_en_linea ?? true),
            'categoryOrder' => (int) ($p->orden_categoria ?? 0),
            'prepTimeMinutes' => $p->tiempo_preparacion_min,
            'optionGroups' => $groups,
            'grupos_opciones' => $groups,
            'image' => $p->imagen ?? '',
            'orders' => $p->pedidos_count,
            'rating' => (float) $p->rating,
            'hasPromo' => $p->tiene_promo,
            'promoPrice' => $p->precio_promo ? (float) $p->precio_promo : null,
            'allergens' => $p->alergenos ?? [],
        ];
    }

    private function fromFrontend(Request $request): array
    {
        $map = [];

        if ($request->has('name')) {
            $map['nombre'] = $request->input('name');
        }
        if ($request->has('description')) {
            $map['descripcion'] = $request->input('description');
        }
        if ($request->has('category')) {
            $map['categoria'] = trim((string) $request->input('category'));
        }
        if ($request->has('bar_type')) {
            $map['bar_type'] = $request->input('bar_type');
        }
        if ($request->has('kitchenStation')) {
            $map['estacion'] = $request->input('kitchenStation') ?: null;
        }
        if ($request->has('ranking_points')) {
            $map['ranking_points'] = $request->input('ranking_points');
        }
        if ($request->has('price')) {
            $map['precio'] = $request->input('price');
        }
        if ($request->has('cost')) {
            $map['costo'] = $request->input('cost');
        }
        if ($request->has('stock')) {
            $map['stock'] = $request->input('stock');
        }
        if ($request->has('status')) {
            $map['status'] = $request->input('status');
        }
        if ($request->has('active')) {
            $map['disponible'] = $request->input('active');
        }
        if ($request->has('featured')) {
            $map['destacado'] = $request->input('featured');
        }
        if ($request->has('onlineOrderable')) {
            $map['orden_en_linea'] = $request->boolean('onlineOrderable');
        }
        if ($request->has('categoryOrder')) {
            $map['orden_categoria'] = (int) $request->input('categoryOrder', 0);
        }
        if ($request->has('prepTimeMinutes')) {
            $map['tiempo_preparacion_min'] = $request->input('prepTimeMinutes');
        }
        if ($request->has('optionGroups') || $request->has('grupos_opciones')) {
            $rawGroups = $request->input('optionGroups', $request->input('grupos_opciones', []));
            $grupos = PedidoPricingService::normalizeOptionGroups($rawGroups);
            // Un tipo Bar Stars por opción solo si existe; si no, la opción usa el del producto.
            $tiposValidos = DrinkType::pluck('slug')->all();
            foreach ($grupos as &$grupo) {
                foreach ($grupo['opciones'] as &$opcion) {
                    if ($opcion['bar_type'] !== null && ! in_array($opcion['bar_type'], $tiposValidos, true)) {
                        $opcion['bar_type'] = null;
                    }
                }
                unset($opcion);
            }
            unset($grupo);
            $map['grupos_opciones'] = $grupos;
        }
        if ($request->has('image')) {
            $map['imagen'] = $request->input('image');
        }
        if ($request->has('hasPromo')) {
            $map['tiene_promo'] = $request->boolean('hasPromo');
            if (! $map['tiene_promo']) {
                $map['precio_promo'] = null;
            }
        }
        if ($request->has('promoPrice')) {
            $map['precio_promo'] = $request->input('promoPrice');
        }
        if ($request->has('allergens')) {
            $map['alergenos'] = $request->input('allergens');
        }
        if ($request->has('rating')) {
            $map['rating'] = $request->input('rating');
        }
        if ($request->has('orders')) {
            $map['pedidos_count'] = $request->input('orders');
        }

        return $map;
    }
}

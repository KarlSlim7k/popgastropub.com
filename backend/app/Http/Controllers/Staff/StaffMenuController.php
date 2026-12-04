<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use Illuminate\Http\Request;

class StaffMenuController extends Controller
{
    public function index(Request $request)
    {
        if ($request->input('scope') === 'all' || $request->boolean('all')) {
            $query = Producto::query();
        } else {
            $query = Producto::beverages();
        }

        $productos = $query->orderBy('categoria')
            ->orderBy('nombre')
            ->get();

        return response()->json($productos->map(fn ($p) => [
            'id' => $p->id,
            'nombre' => $p->nombre,
            'categoria' => $p->categoria,
            'precio' => (float) $p->precio,
            'disponible' => (bool) $p->disponible,
            'orden_en_linea' => (bool) ($p->orden_en_linea ?? true),
            'stock' => $p->stock,
            'imagen' => $p->imagen,
        ]));
    }

    public function toggleDisponibilidad(Request $request, $id)
    {
        $producto = Producto::findOrFail($id);
        $producto->update(['disponible' => ! $producto->disponible]);

        return response()->json([
            'id' => $producto->id,
            'disponible' => (bool) $producto->disponible,
            'orden_en_linea' => (bool) $producto->orden_en_linea,
        ]);
    }

    public function toggleOrdenEnLinea(Request $request, $id)
    {
        $producto = Producto::findOrFail($id);
        $producto->update(['orden_en_linea' => ! $producto->orden_en_linea]);

        return response()->json([
            'id' => $producto->id,
            'disponible' => (bool) $producto->disponible,
            'orden_en_linea' => (bool) $producto->orden_en_linea,
        ]);
    }
}

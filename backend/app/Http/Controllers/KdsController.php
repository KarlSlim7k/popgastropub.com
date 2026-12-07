<?php

namespace App\Http\Controllers;

use App\Http\Resources\KdsItemResource;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Services\KdsService;
use App\Services\PedidoVersion;
use Illuminate\Http\Request;

class KdsController extends Controller
{
    public function index(Request $request, string $estacion)
    {
        $this->autorizarEstacion($request, $estacion);

        $version = PedidoVersion::current();
        if ($request->query('version') === $version) {
            return response()->json(['unchanged' => true, 'version' => $version, 'server_time' => now()->toIso8601String()]);
        }

        $pedidos = KdsService::listar($estacion)->map(fn (Pedido $p) => [
            'id' => $p->id,
            'etiqueta' => $p->mesa ? "Mesa {$p->mesa->numero}" : $p->folio,
            'tipo_entrega' => $p->tipo_entrega,
            'estado' => $p->estado,
            'notas' => $p->notas,
            'confirmado_at' => ($p->confirmado_at ?? $p->created_at)?->toIso8601String(),
            'minutos' => (int) max(0, ($p->confirmado_at ?? $p->created_at)?->diffInMinutes(now()) ?? 0),
            'items' => KdsItemResource::collection($p->itemsRelation)->resolve(),
        ])->values();

        return response()->json([
            'version' => $version,
            'estacion' => $estacion,
            'data' => $pedidos,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function updateItem(Request $request, int $id)
    {
        $validated = $request->validate(['estado' => 'required|in:pendiente,preparando,listo']);

        $r = KdsService::cambiarEstado($id, $validated['estado'], $request->user());

        return response()->json([
            'item' => (new KdsItemResource($r['item']))->resolve(),
            'pedido_estado' => $r['pedido']->estado,
        ]);
    }

    public function productos(Request $request, string $estacion)
    {
        $this->autorizarEstacion($request, $estacion);

        return response()->json([
            'data' => KdsService::productos($estacion)->map(fn ($p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'categoria' => $p->categoria,
                'agotado' => ! $p->disponible,
            ])->values(),
        ]);
    }

    public function agotado(Request $request, int $id)
    {
        $validated = $request->validate([
            'agotado' => 'required|boolean',
            'estacion' => 'required|in:cocina,barra,barra2',
        ]);
        $this->autorizarEstacion($request, $validated['estacion']);

        $producto = KdsService::alternarAgotado($id, $validated['estacion'], (bool) $validated['agotado']);

        return response()->json(['id' => $producto->id, 'agotado' => ! $producto->disponible]);
    }

    private function autorizarEstacion(Request $request, string $estacion): void
    {
        abort_unless(in_array($estacion, PedidoItem::ESTACIONES, true), 404);
        abort_unless($request->user()->hasPermission('kds.' . $estacion), 403, 'No autorizado');
    }
}

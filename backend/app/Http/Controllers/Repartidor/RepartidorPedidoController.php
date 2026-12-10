<?php

namespace App\Http\Controllers\Repartidor;

use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Services\EventoService;
use App\Services\PedidoNotificationService;
use App\Services\PedidoStatusService;
use Illuminate\Http\Request;

class RepartidorPedidoController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $pedidos = Pedido::with(['itemsRelation', 'repartidor'])
            ->where('repartidor_id', $user->id)
            ->where('tipo_entrega', 'domicilio')
            ->where(function ($query) {
                $query->whereIn('estado', ['pendiente', 'confirmado', 'en_preparacion', 'listo', 'en_camino'])
                    ->orWhere(function ($sub) {
                        $sub->where('estado', 'entregado')
                            ->whereDate('entregado_at', now('America/Mexico_City')->toDateString());
                    });
            })
            ->orderByRaw("CASE estado WHEN 'en_camino' THEN 1 WHEN 'listo' THEN 2 WHEN 'en_preparacion' THEN 3 WHEN 'confirmado' THEN 4 WHEN 'pendiente' THEN 5 ELSE 6 END")
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => PedidoResource::collection($pedidos)->resolve(),
        ]);
    }

    public function actualizarEstado(Request $request, int $id)
    {
        $user = $request->user();
        $pedido = Pedido::findOrFail($id);

        if ((int) $pedido->repartidor_id !== (int) $user->id && $user->role !== 'admin') {
            abort(403, 'Este pedido no está asignado a tu cuenta.');
        }

        $validated = $request->validate([
            'estado' => 'required|in:en_camino,entregado',
        ]);

        $estadoAnterior = $pedido->estado;
        $resultado = PedidoStatusService::cambiar($pedido->id, $validated, $user);

        if ($resultado['cambiado']) {
            PedidoNotificationService::notifyStatusChange($resultado['pedido'], $estadoAnterior);

            if ($validated['estado'] === 'entregado') {
                EventoService::emitir(
                    'pedido_entregado_repartidor',
                    EventoService::rolesCon('pedidos.cobrar'),
                    'Entrega completada #' . $resultado['pedido']->folio,
                    sprintf(
                        '%s entregó el pedido ($%s MXN · %s). Pendiente de liquidar en oficina.',
                        $user->name,
                        number_format((float) $resultado['pedido']->total, 2),
                        strtoupper((string) $resultado['pedido']->metodo_pago)
                    ),
                    '/oficina/pedidos',
                    ['pedido_id' => $resultado['pedido']->id, 'folio' => $resultado['pedido']->folio]
                );
            }
        }

        return response()->json([
            'message' => 'Estado actualizado.',
            'pedido' => new PedidoResource($resultado['pedido']->fresh(['itemsRelation', 'repartidor'])),
        ]);
    }

    public function actualizarUbicacion(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $actualizados = Pedido::where('repartidor_id', $user->id)
            ->where('tipo_entrega', 'domicilio')
            ->where('estado', 'en_camino')
            ->update([
                'repartidor_lat' => $validated['lat'],
                'repartidor_lng' => $validated['lng'],
                'repartidor_ubicacion_at' => now(),
            ]);

        return response()->json([
            'ok' => true,
            'pedidos_actualizados' => $actualizados,
        ]);
    }

    public function registrarPushToken(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:255',
        ]);

        $request->user()->update([
            'expo_push_token' => $validated['token'],
        ]);

        return response()->json(['ok' => true]);
    }
}

<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Mesero;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Services\AtribucionBebidaService;
use Illuminate\Http\Request;

/** Asignar o reasignar el mesero de un pedido completo o de un ítem (bebida). */
class OficinaMeseroController extends Controller
{
    public function lista()
    {
        return response()->json([
            'data' => Mesero::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function pedido(Request $request, int $id, AtribucionBebidaService $service)
    {
        $pedido = Pedido::findOrFail($id);

        return $this->asignar($request, $pedido, null, $service);
    }

    public function item(Request $request, int $id, int $itemId, AtribucionBebidaService $service)
    {
        $pedido = Pedido::findOrFail($id);
        $item = PedidoItem::where('pedido_id', $pedido->id)->findOrFail($itemId);

        return $this->asignar($request, $pedido, $item, $service);
    }

    private function asignar(Request $request, Pedido $pedido, ?PedidoItem $item, AtribucionBebidaService $service)
    {
        $datos = $request->validate([
            'mesero_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('meseros', 'id')->where('activo', true)->whereNull('deleted_at')],
        ]);

        // Con el pedido cobrado ya hay ventas en el ranking: solo quien tenga el permiso las mueve.
        if ($pedido->cobrado_at && ! $request->user()->hasPermission('pedidos.reasignar_mesero_post_cobro')) {
            abort(403, 'Solo un administrador puede reasignar el mesero de un pedido ya cobrado.');
        }

        $resultado = $service->asignar($pedido, $item, Mesero::findOrFail($datos['mesero_id']));

        $mensaje = 'Mesero asignado.';
        if ($resultado['logs_actualizados'] > 0) {
            $mensaje .= " Se movieron {$resultado['logs_actualizados']} venta(s) pendiente(s) del ranking.";
        }
        if ($resultado['logs_aprobados'] > 0) {
            $mensaje .= " {$resultado['logs_aprobados']} venta(s) ya aprobada(s) no se modificaron: ajusta los puntos a mano si hace falta.";
        }

        return response()->json([
            'message' => $mensaje,
            'logs_actualizados' => $resultado['logs_actualizados'],
            'logs_aprobados_sin_cambio' => $resultado['logs_aprobados'],
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation', 'mesa', 'mesero', 'pagos.registradoPor'])),
        ]);
    }
}

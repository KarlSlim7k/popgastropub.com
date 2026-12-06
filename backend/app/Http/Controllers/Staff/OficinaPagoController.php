<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePagoRequest;
use App\Http\Resources\PagoResource;
use App\Http\Resources\PedidoResource;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PagoService;
use App\Services\PedidoConfigService;
use Illuminate\Http\Request;

class OficinaPagoController extends Controller
{
    public function index(int $id)
    {
        return $this->respuesta(Pedido::findOrFail($id), 200);
    }

    public function store(StorePagoRequest $request, int $id)
    {
        Pedido::findOrFail($id);

        if (! PedidoConfigService::cobroOficinaActivo()) {
            return response()->json(['message' => 'El cobro desde oficina está desactivado.'], 422);
        }

        ['pago' => $pago, 'creado' => $creado] = PagoService::registrar($id, $request->validated(), $request->user());

        return $this->respuesta(Pedido::findOrFail($id), $creado ? 201 : 200, $pago);
    }

    public function anular(Request $request, int $id)
    {
        $datos = $request->validate(['motivo' => 'nullable|string|max:255']);

        $pago = PagoService::anular($id, $request->user(), $datos['motivo'] ?? null);

        return $this->respuesta(Pedido::findOrFail($pago->pedido_id), 200, $pago, 'Pago anulado.');
    }

    private function respuesta(Pedido $pedido, int $status, ?Pago $pago = null, ?string $message = null)
    {
        $pedido->load(['itemsRelation', 'mesa', 'mesero', 'pagos.registradoPor']);

        return response()->json(array_filter([
            'message' => $message ?? ($status === 201 ? 'Pago registrado.' : ($pago ? 'El pago ya había sido registrado.' : null)),
            'cobro_activo' => PedidoConfigService::cobroOficinaActivo(),
            'pago' => $pago ? new PagoResource($pago->load('registradoPor')) : null,
            'pagos' => PagoResource::collection($pedido->pagos)->resolve(),
            'pedido' => new PedidoResource($pedido),
        ], fn ($v) => $v !== null), $status);
    }
}

<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Lista y asignación de repartidores a pedidos a domicilio (oficina y admin). */
class OficinaRepartidorController extends Controller
{
    public function lista()
    {
        $repartidores = User::where('role', 'repartidor')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'inactivo');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return response()->json([
            'data' => $repartidores->map(fn (User $u) => [
                'id' => $u->id,
                'nombre' => $u->name,
                'telefono' => $u->phone,
            ]),
        ]);
    }

    public function asignar(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);

        if ($pedido->tipo_entrega !== 'domicilio') {
            throw ValidationException::withMessages([
                'tipo_entrega' => ['Solo los pedidos a domicilio pueden asignarse a un repartidor.'],
            ]);
        }

        $datos = $request->validate([
            'repartidor_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('role', 'repartidor')->whereNull('deleted_at');
                }),
            ],
        ]);

        $repartidorId = $datos['repartidor_id'] ?? null;
        $pedido->update(['repartidor_id' => $repartidorId]);

        $repartidor = $repartidorId ? User::find($repartidorId) : null;
        if ($repartidor && $repartidor->expo_push_token) {
            $this->enviarPushExpo(
                $repartidor->expo_push_token,
                'Nueva entrega asignada #' . $pedido->folio,
                sprintf(
                    '%s · Total $%s MXN (%s)',
                    $pedido->cliente_nombre ?: 'Cliente',
                    number_format((float) $pedido->total, 2),
                    strtoupper((string) $pedido->metodo_pago)
                ),
                ['pedido_id' => $pedido->id, 'folio' => $pedido->folio]
            );
        }

        return response()->json([
            'message' => $repartidor ? "Repartidor {$repartidor->name} asignado." : 'Repartidor desasignado.',
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation', 'mesa', 'mesero', 'repartidor', 'pagos.registradoPor'])),
        ]);
    }

    private function enviarPushExpo(string $expoToken, string $title, string $body, array $data = []): void
    {
        try {
            Http::timeout(4)->post('https://exp.host/--/api/v2/push/send', [
                'to' => $expoToken,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);
        } catch (\Throwable) {
            // No bloquear la asignación si Expo Push falla
        }
    }
}

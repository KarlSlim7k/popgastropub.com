<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Services\ComandaService;
use App\Services\HojaSoftrestaurant;
use App\Services\PedidoConfigService;
use Illuminate\Http\Request;

class StaffComandaController extends Controller
{
    public function show(Request $request, int $id, string $estacion)
    {
        $this->autorizarEstacion($request, $estacion);
        $comanda = ComandaService::datos(Pedido::findOrFail($id), $estacion, $this->ronda($request));
        abort_if($comanda === null, 404, 'No hay productos para esta estación.');

        return response()->json(['comanda' => $comanda]);
    }

    public function impresa(Request $request, int $id, string $estacion)
    {
        $this->autorizarEstacion($request, $estacion);
        ComandaService::marcar(Pedido::findOrFail($id), $estacion, $this->ronda($request));

        return response()->json(['message' => 'Impresión registrada.']);
    }

    public function reclamar()
    {
        return response()->json([
            'activo' => PedidoConfigService::comandasAutoActivas(),
            'comandas' => ComandaService::reclamarAutomaticas(),
        ]);
    }

    public function hojaSr(int $id)
    {
        return response()->json(['texto' => HojaSoftrestaurant::texto(Pedido::findOrFail($id))]);
    }

    /** El tablero ve ambas estaciones; cocina y barra solo la suya. */
    private function autorizarEstacion(Request $request, string $estacion): void
    {
        abort_unless(in_array($estacion, PedidoItem::ESTACIONES, true), 404);
        $user = $request->user();
        abort_unless(
            $user->hasPermission('pedidos.ver_tablero') || $user->hasPermission('kds.' . $estacion),
            403,
            'Esta comanda no es de tu estación.'
        );
    }

    private function ronda(Request $request): ?int
    {
        $ronda = $request->validate(['ronda' => 'nullable|integer|min:1|max:1000'])['ronda'] ?? null;

        return $ronda === null ? null : (int) $ronda;
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Resources\FacturaResource;
use App\Jobs\SendFacturaToAccountant;
use App\Models\Factura;
use App\Models\Pedido;
use App\Services\PuntosService;
use App\Services\ReciboPedidoPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Acciones del cliente sobre sus pedidos en línea: reclamar puntos y facturar. */
class PedidoClienteController extends Controller
{
    /**
     * Vincula a la cuenta pedidos hechos como invitado. El token de seguimiento
     * es la prueba de que el pedido es de quien lo reclama.
     */
    public function reclamar(Request $request, PuntosService $puntosService)
    {
        $user = $request->user();
        abort_unless($user->role === 'cliente', 403, 'Solo los clientes pueden reclamar puntos.');

        $validated = $request->validate([
            'pedidos' => 'required|array|min:1|max:10',
            'pedidos.*.folio' => 'required|string|max:40',
            'pedidos.*.token' => 'required|string|max:100',
        ]);

        $reclamados = [];

        foreach ($validated['pedidos'] as $entry) {
            $result = DB::transaction(function () use ($entry, $user, $puntosService) {
                $pedido = Pedido::where('folio', $entry['folio'])->lockForUpdate()->first();

                if (! $pedido
                    || ! $pedido->tracking_token
                    || ! hash_equals((string) $pedido->tracking_token, $entry['token'])
                    || ! $pedido->esReclamable()) {
                    return null;
                }

                $pedido->update(['user_id' => $user->id]);

                // Si aún no se entrega, los puntos se acreditan al marcarlo como entregado.
                $abono = $pedido->estado === 'entregado'
                    ? $puntosService->asignarPuntosPorPedido($pedido)
                    : null;

                return [
                    'folio' => $pedido->folio,
                    'puntos' => $abono['puntos_acreditados'] ?? 0,
                    'pendiente_entrega' => $pedido->estado !== 'entregado',
                ];
            });

            if ($result) {
                $reclamados[] = $result;
            }
        }

        return response()->json([
            'reclamados' => $reclamados,
            'puntos_acreditados' => array_sum(array_column($reclamados, 'puntos')),
            'nuevo_saldo' => (int) $user->fresh()->points,
        ]);
    }

    /** Solicita factura de un pedido propio; el comprobante se genera y adjunta solo. */
    public function facturar(Request $request, string $folio, ReciboPedidoPdf $recibo)
    {
        $user = $request->user();

        $validated = $request->validate([
            'rfc' => 'required|string|max:13',
            'razon_social' => 'required|string|max:255',
            'regimen_fiscal' => 'required|string|max:255',
            'codigo_postal' => 'required|string|max:5',
            'uso_cfdi' => 'required|string|max:255',
            'email' => 'required|email|max:255',
        ]);

        $path = null;

        try {
            $factura = DB::transaction(function () use ($folio, $user, $validated, $recibo, &$path) {
                $pedido = Pedido::where('folio', $folio)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless($pedido->estado === 'entregado', 422, 'Podrás facturar cuando el pedido esté entregado.');

                $duplicada = Factura::where('pedido_id', $pedido->id)->where('estado', '!=', 'rechazada')->exists();
                abort_if($duplicada, 409, 'Este pedido ya tiene una solicitud de factura.');

                $path = "tickets/pedido-{$pedido->folio}-" . Str::lower(Str::random(8)) . '.pdf';
                Storage::disk('local')->put($path, $recibo->render($pedido->load('itemsRelation')));

                return Factura::create($validated + [
                    'user_id' => $user->id,
                    'pedido_id' => $pedido->id,
                    'ticket_path' => $path,
                    'estado' => 'recibida',
                ]);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        SendFacturaToAccountant::dispatch($factura);
        \App\Services\EventoService::emitir('factura', \App\Services\EventoService::rolesCon('facturas.ver'), 'Factura nueva', ($factura->razon_social ?? '') . ' · ' . ($factura->rfc ?? ''), '/admin/facturacion');

        return response()->json([
            'factura' => new FacturaResource($factura->fresh()),
            'message' => 'Solicitud de factura recibida.',
        ], 201);
    }
}

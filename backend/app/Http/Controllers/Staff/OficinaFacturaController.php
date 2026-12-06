<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use App\Services\AuditoriaOperativa;
use App\Services\FacturaStatusService;
use Illuminate\Http\Request;

/** Facturas para oficina: lectura y una sola transición (a enviada_contadores). */
class OficinaFacturaController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 20), 100);
        $query = Factura::orderByDesc('created_at');

        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (Factura $f) => $this->payload($f))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(int $id)
    {
        return response()->json($this->payload(Factura::findOrFail($id)));
    }

    public function enviada(Request $request, int $id)
    {
        $factura = Factura::findOrFail($id);

        if ($factura->estado === 'enviada_contadores') {
            return response()->json(['message' => 'Esta factura ya fue marcada como enviada.'], 422);
        }
        if (! in_array($factura->estado, FacturaStatusService::ORIGEN_ENVIADA, true)) {
            return response()->json(['message' => 'Esta factura ya no se puede marcar como enviada.'], 422);
        }

        $nota = $request->validate(['nota' => 'nullable|string|max:255'])['nota'] ?? null;
        $antes = ['estado' => $factura->estado];

        $factura = FacturaStatusService::cambiar($factura, 'enviada_contadores', $request->user(), $nota);

        AuditoriaOperativa::log('factura.enviada_contadores', $factura, $antes, ['estado' => $factura->estado], $request->user());

        return response()->json($this->payload($factura));
    }

    private function payload(Factura $f): array
    {
        return [
            'id' => $f->id,
            'folio' => 'F-'.str_pad((string) $f->id, 4, '0', STR_PAD_LEFT),
            'pedido_id' => $f->pedido_id,
            'rfc' => $f->rfc,
            'razon_social' => $f->razon_social,
            'regimen_fiscal' => $f->regimen_fiscal,
            'codigo_postal' => $f->codigo_postal,
            'uso_cfdi' => $f->uso_cfdi,
            'email' => $f->email,
            'estado' => $f->estado,
            'puede_marcar_enviada' => in_array($f->estado, FacturaStatusService::ORIGEN_ENVIADA, true),
            'created_at' => $f->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Factura;
use App\Models\FacturaStatusLog;
use App\Services\FacturaStatusService;
use App\Services\FacturaAccountantMailer;
use App\Services\TicketStorage;
use Illuminate\Http\Request;

class FacturaController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 20), 100);
        $query = Factura::with('user')->orderBy('created_at', 'desc');

        if ($request->input('from')) $query->whereDate('created_at', '>=', $request->input('from'));
        if ($request->input('to')) $query->whereDate('created_at', '<=', $request->input('to'));
        if ($request->input('estado')) $query->where('estado', $request->input('estado'));

        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => ['current_page' => $paginated->currentPage(), 'last_page' => $paginated->lastPage(), 'total' => $paginated->total()],
        ]);
    }

    public function show($id)
    {
        $factura = Factura::with('user')->findOrFail($id);

        return response()->json($factura);
    }

    public function updateStatus(Request $request, $id)
    {
        $status = $request->input('status') ?? $request->input('estado');

        $validated = validator(['estado' => $status], [
            'estado' => 'required|in:recibida,en_proceso,enviada_contadores,completada,rechazada',
        ])->validate();

        $factura = FacturaStatusService::cambiar(
            Factura::findOrFail($id),
            $validated['estado'],
            $request->user(),
            $request->input('nota'),
        );

        return response()->json($factura);
    }

    public function statusLog($id)
    {
        $factura = Factura::findOrFail($id);
        return response()->json(
            FacturaStatusLog::where('factura_id', $factura->id)
                ->with('user:id,name')
                ->orderByDesc('created_at')
                ->get()
        );
    }

    public function ticket($id, Request $request)
    {
        $factura = Factura::findOrFail($id);
        $disk = TicketStorage::diskFor($factura->ticket_path);

        abort_unless($disk->exists($factura->ticket_path), 404, 'Ticket no encontrado.');

        return $request->boolean('download')
            ? $disk->download($factura->ticket_path)
            : response()->file($disk->path($factura->ticket_path));
    }

    public function retryAccountantEmail($id, FacturaAccountantMailer $mailer)
    {
        $factura = Factura::findOrFail($id);
        $sent = $mailer->deliver($factura);

        return response()->json([
            'factura' => $factura->fresh(),
            'message' => $sent ? 'Correo enviado a contadores.' : 'No se pudo enviar. Se reintentará automáticamente.',
        ], $sent ? 200 : 202);
    }
}

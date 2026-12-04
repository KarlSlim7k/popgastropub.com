<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Models\Producto;
use App\Models\Setting;
use App\Services\PedidoConfigService;
use App\Services\PedidoNotificationService;
use App\Services\PedidoVersion;
use App\Services\PuntosService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StaffPedidoController extends Controller
{
    private const TRANSITIONS = [
        'pendiente' => ['confirmado', 'cancelado'],
        'confirmado' => ['en_preparacion', 'cancelado'],
        'en_preparacion' => ['listo', 'cancelado'],
        'listo' => ['en_camino', 'entregado', 'cancelado'],
        'en_camino' => ['entregado', 'cancelado'],
        'entregado' => [],
        'cancelado' => [],
    ];

    public function index(Request $request)
    {
        // La marca se lee antes de consultar: si algo cambia a la mitad, el siguiente ciclo lo recoge.
        $version = PedidoVersion::current();
        if ($request->query('version') === $version) {
            return response()->json([
                'unchanged' => true,
                'version' => $version,
                'server_time' => now()->toIso8601String(),
            ]);
        }

        $query = Pedido::with(['itemsRelation', 'validatorUser']);

        $filter = (string) ($request->input('bucket') ?: $request->input('estado') ?: '');

        // Los archivados solo se listan en su propia pestaña.
        $filter === 'archivados'
            ? $query->whereNotNull('archivado_at')
            : $query->whereNull('archivado_at');

        if (! in_array($filter, ['', 'all', 'todos', 'archivados'], true)) {
            if ($filter === 'activos') {
                $query->whereIn('estado', ['pendiente', 'confirmado', 'en_preparacion', 'listo', 'en_camino']);
            } elseif ($filter === 'pendientes') {
                $query->where('estado', 'pendiente');
            } elseif ($filter === 'en_cocina' || $filter === 'cocina') {
                $query->whereIn('estado', ['confirmado', 'en_preparacion']);
            } elseif ($filter === 'por_entregar' || $filter === 'listos') {
                $query->whereIn('estado', ['listo', 'en_camino']);
            } elseif ($filter === 'historial_hoy') {
                $todayStart = Carbon::now('America/Mexico_City')->startOfDay()->utc();
                $query->whereIn('estado', ['entregado', 'cancelado'])
                    ->where('updated_at', '>=', $todayStart);
            } elseif ($filter === 'completados') {
                $query->where('estado', 'entregado');
            } elseif ($filter === 'cancelados') {
                $query->where('estado', 'cancelado');
            } else {
                $query->where('estado', $filter);
            }
        }

        $perPage = min((int) $request->input('per_page', 30), 100);
        $paginated = $query->orderByDesc('created_at')->paginate($perPage);

        $todayStart = Carbon::now('America/Mexico_City')->startOfDay()->utc();
        $pendingCount = Pedido::whereNull('archivado_at')->where('estado', 'pendiente')->count();
        $enCocinaCount = Pedido::whereNull('archivado_at')->whereIn('estado', ['confirmado', 'en_preparacion'])->count();
        $porEntregarCount = Pedido::whereNull('archivado_at')->whereIn('estado', ['listo', 'en_camino'])->count();
        $historialHoyCount = Pedido::whereNull('archivado_at')->whereIn('estado', ['entregado', 'cancelado'])
            ->where('updated_at', '>=', $todayStart)
            ->count();
        $allCount = Pedido::whereNull('archivado_at')->count();

        $counts = [
            'pendiente' => $pendingCount,
            'en_cocina' => $enCocinaCount,
            'por_entregar' => $porEntregarCount,
            'historial_hoy' => $historialHoyCount,
            'all' => $allCount,
            // Aliases
            'pendientes' => $pendingCount,
            'cocina' => $enCocinaCount,
            'listos' => $porEntregarCount,
            'activos' => $pendingCount + $enCocinaCount + $porEntregarCount,
            'entregados' => Pedido::whereNull('archivado_at')->where('estado', 'entregado')->count(),
            'cancelados' => Pedido::whereNull('archivado_at')->where('estado', 'cancelado')->count(),
            'todos' => $allCount,
            'archivados' => Pedido::whereNotNull('archivado_at')->count(),
        ];

        $config = PedidoConfigService::getGroup();
        $recepcionActiva = filter_var($config['recepcion_activa'] ?? true, FILTER_VALIDATE_BOOLEAN);

        return response()->json([
            'version' => $version,
            'data' => PedidoResource::collection($paginated->items())->resolve(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
            'counts' => $counts,
            'recepcion_activa' => $recepcionActiva,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function poll(Request $request)
    {
        $since = $request->query('since');
        $query = Pedido::with(['itemsRelation']);

        if ($since) {
            $query->where('updated_at', '>', Carbon::parse($since));
        }

        $updated = $query->orderByDesc('updated_at')->limit(50)->get();
        $latestUpdated = Pedido::max('updated_at');
        $config = PedidoConfigService::getGroup();

        return response()->json([
            'has_updates' => $updated->isNotEmpty(),
            'pending_count' => Pedido::where('estado', 'pendiente')->count(),
            'latest_updated_at' => $latestUpdated ? Carbon::parse($latestUpdated)->toIso8601String() : null,
            'recepcion_activa' => filter_var($config['recepcion_activa'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'updated_orders' => PedidoResource::collection($updated)->resolve(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function toggleRecepcion(Request $request)
    {
        $config = PedidoConfigService::getGroup();
        $current = filter_var($config['recepcion_activa'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $newState = $request->has('recepcion_activa')
            ? $request->boolean('recepcion_activa')
            : ! $current;

        Setting::updateOrCreate(
            ['group' => 'pedidos', 'key' => 'recepcion_activa'],
            ['value' => $newState ? 'true' : 'false']
        );
        PedidoVersion::bump();

        return response()->json([
            'message' => $newState ? 'Recepción de pedidos activada.' : 'Recepción de pedidos pausada.',
            'recepcion_activa' => $newState,
        ]);
    }

    public function show(int $id)
    {
        $pedido = Pedido::with(['itemsRelation', 'statusLogs.user', 'validatorUser'])->findOrFail($id);

        return response()->json([
            'pedido' => new PedidoResource($pedido),
        ]);
    }

    public function comprobante(int $id)
    {
        $pedido = Pedido::findOrFail($id);
        if (! $pedido->comprobante_path || ! Storage::disk('local')->exists($pedido->comprobante_path)) {
            return response()->json(['message' => 'Comprobante no encontrado.'], 404);
        }

        return response()->file(Storage::disk('local')->path($pedido->comprobante_path));
    }

    public function validarPago(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        $user = $request->user();

        $validated = $request->validate([
            'referencia' => 'nullable|string|max:100',
        ]);

        $pedido->update([
            'pago_validado_at' => $pedido->pago_validado_at ?? now(),
            'pago_validado_por' => $user->id,
            'estado_pago' => 'pagado',
            'transferencia_referencia' => $validated['referencia'] ?? $pedido->transferencia_referencia,
        ]);

        PedidoStatusLog::create([
            'pedido_id' => $pedido->id,
            'changed_by' => $user->id,
            'from_status' => $pedido->estado,
            'to_status' => $pedido->estado,
            'comentario' => 'Pago SPEI validado por ' . $user->name,
        ]);

        return response()->json([
            'message' => 'Pago validado exitosamente.',
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation', 'statusLogs'])),
        ]);
    }

    public function updateStatus(Request $request, int $id)
    {
        $pedido = Pedido::with('itemsRelation')->findOrFail($id);
        $user = $request->user();

        $validated = $request->validate([
            'estado' => 'required|in:pendiente,confirmado,en_preparacion,listo,en_camino,entregado,cancelado',
            'tiempo_estimado_min' => 'nullable|integer|min:5|max:180',
            'motivo_cancelacion' => 'required_if:estado,cancelado|nullable|string|max:255',
        ]);

        $nuevoEstado = $validated['estado'];
        $estadoAnterior = $pedido->estado;

        if ($estadoAnterior === $nuevoEstado) {
            return response()->json([
                'message' => 'Estado sin cambios.',
                'pedido' => new PedidoResource($pedido),
            ]);
        }

        $allowed = self::TRANSITIONS[$estadoAnterior] ?? [];
        if (! in_array($nuevoEstado, $allowed, true)) {
            throw ValidationException::withMessages([
                'estado' => ["Transición inválida de '{$estadoAnterior}' a '{$nuevoEstado}'."],
            ]);
        }

        if ($nuevoEstado === 'en_camino' && $pedido->tipo_entrega === 'recoger') {
            throw ValidationException::withMessages([
                'estado' => ['Un pedido para recoger en sucursal no puede marcarse como en camino.'],
            ]);
        }

        if (in_array($nuevoEstado, ['en_camino', 'entregado'], true) && $pedido->metodo_pago === 'transferencia' && $pedido->pago_validado_at === null) {
            throw ValidationException::withMessages([
                'estado' => ['No se puede avanzar el pedido con pago por transferencia sin antes validar el comprobante de pago.'],
            ]);
        }

        if ($nuevoEstado === 'cancelado' && empty(trim((string) ($validated['motivo_cancelacion'] ?? '')))) {
            throw ValidationException::withMessages([
                'motivo_cancelacion' => ['El motivo de cancelación es obligatorio.'],
            ]);
        }

        $updateData = ['estado' => $nuevoEstado];
        if (isset($validated['tiempo_estimado_min'])) {
            $updateData['tiempo_estimado_min'] = (int) $validated['tiempo_estimado_min'];
        }

        $now = now();
        match ($nuevoEstado) {
            'confirmado' => $updateData['confirmado_at'] = $pedido->confirmado_at ?? $now,
            'en_preparacion' => $updateData['en_preparacion_at'] = $pedido->en_preparacion_at ?? $now,
            'listo' => $updateData['listo_at'] = $pedido->listo_at ?? $now,
            'en_camino' => $updateData['en_camino_at'] = $pedido->en_camino_at ?? $now,
            'entregado' => [
                $updateData['entregado_at'] = $pedido->entregado_at ?? $now,
                $updateData['estado_pago'] = 'pagado',
            ],
            'cancelado' => [
                $updateData['cancelado_at'] = $pedido->cancelado_at ?? $now,
                $updateData['motivo_cancelacion'] = trim((string) $validated['motivo_cancelacion']),
            ],
            default => null,
        };

        $pedido->update($updateData);

        PedidoStatusLog::create([
            'pedido_id' => $pedido->id,
            'changed_by' => $user->id,
            'from_status' => $estadoAnterior,
            'to_status' => $nuevoEstado,
            'comentario' => $nuevoEstado === 'cancelado'
                ? 'Cancelado: ' . $updateData['motivo_cancelacion']
                : 'Estado actualizado a ' . $nuevoEstado,
        ]);

        if ($nuevoEstado === 'entregado') {
            foreach ($pedido->itemsRelation as $item) {
                if ($item->producto_id) {
                    Producto::where('id', $item->producto_id)->increment('pedidos_count', max(1, (int) $item->cantidad));
                }
            }
            app(PuntosService::class)->asignarPuntosPorPedido($pedido);
        }

        PedidoNotificationService::notifyStatusChange($pedido->fresh());

        return response()->json([
            'message' => 'Estado del pedido actualizado exitosamente.',
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation', 'statusLogs'])),
        ]);
    }

    public function archivar(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        $archivar = $request->validate(['archivar' => 'required|boolean'])['archivar'];

        if ($archivar) {
            $this->assertFinalizado($pedido);
        }

        $pedido->update(['archivado_at' => $archivar ? now() : null]);

        return response()->json([
            'message' => $archivar ? 'Pedido archivado.' : 'Pedido restaurado.',
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation'])),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        $this->assertFinalizado($pedido);

        $comprobante = $pedido->comprobante_path;
        // Ítems e historial se borran en cascada. Los POP Points ya acreditados se conservan.
        $pedido->delete();

        if ($comprobante) {
            Storage::disk('local')->delete($comprobante);
        }

        Log::info('Pedido eliminado', ['folio' => $pedido->folio, 'admin_id' => $request->user()->id]);

        return response()->json(['message' => 'Pedido eliminado.']);
    }

    private function assertFinalizado(Pedido $pedido): void
    {
        if (! in_array($pedido->estado, ['entregado', 'cancelado'], true)) {
            throw ValidationException::withMessages([
                'estado' => ['Solo se pueden archivar o eliminar pedidos entregados o cancelados.'],
            ]);
        }
    }

    public function impreso(int $id)
    {
        $pedido = Pedido::findOrFail($id);
        $pedido->increment('impresiones_count');
        if (! $pedido->impreso_at) {
            $pedido->update(['impreso_at' => now()]);
        }

        return response()->json([
            'message' => 'Impresión registrada.',
            'pedido' => new PedidoResource($pedido->fresh(['itemsRelation'])),
        ]);
    }
}

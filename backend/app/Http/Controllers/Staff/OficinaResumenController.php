<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Services\PedidoConfigService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Panel de oficina: resumen estratégico y alertas. Solo lectura. */
class OficinaResumenController extends Controller
{
    private const TZ = 'America/Mexico_City';
    private const MAX_DIAS = 31;
    private const MAX_ALERTAS = 5;

    public function resumen(Request $request)
    {
        [$desde, $hasta] = $this->rango($request);
        $ini = $desde->copy()->utc();
        $fin = $hasta->copy()->utc();

        // Ventas cobradas = pagos vigentes registrados en el rango.
        $pagos = Pago::vigentes()
            ->whereBetween('pagos.created_at', [$ini, $fin])
            ->join('pedidos', 'pedidos.id', '=', 'pagos.pedido_id')
            ->get(['pagos.metodo', 'pagos.monto', 'pagos.pedido_id', 'pedidos.canal_origen']);

        $ventas = round((float) $pagos->sum('monto'), 2);
        $pedidosCobrados = $pagos->pluck('pedido_id')->unique()->count();

        $porMetodo = $pagos->groupBy('metodo')->map(fn ($g, $metodo) => [
            'metodo' => $metodo,
            'pagos' => $g->count(),
            'ventas' => round((float) $g->sum('monto'), 2),
        ])->values();

        $pedidosPorCanal = Pedido::where('estado', '!=', 'cancelado')
            ->whereBetween('created_at', [$ini, $fin])
            ->selectRaw('canal_origen, count(*) as total')
            ->groupBy('canal_origen')
            ->pluck('total', 'canal_origen');
        $ventasPorCanal = $pagos->groupBy('canal_origen')->map(fn ($g) => round((float) $g->sum('monto'), 2));

        $porCanal = $pedidosPorCanal->keys()->merge($ventasPorCanal->keys())->unique()->map(fn ($canal) => [
            'canal' => $canal,
            'pedidos' => (int) ($pedidosPorCanal[$canal] ?? 0),
            'ventas' => (float) ($ventasPorCanal[$canal] ?? 0),
        ])->sortByDesc('ventas')->values();

        $top = PedidoItem::query()
            ->join('pedidos', 'pedidos.id', '=', 'pedido_items.pedido_id')
            ->where('pedidos.estado', '!=', 'cancelado')
            ->whereBetween('pedidos.created_at', [$ini, $fin])
            ->selectRaw('pedido_items.nombre_snapshot as nombre, sum(pedido_items.cantidad) as cantidad, sum(pedido_items.subtotal) as ventas')
            ->groupBy('pedido_items.nombre_snapshot')
            ->orderByDesc('cantidad')
            ->orderByDesc('ventas')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'nombre' => $r->nombre,
                'cantidad' => (int) $r->cantidad,
                'ventas' => round((float) $r->ventas, 2),
            ]);

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ventas_cobradas' => $ventas,
            'pedidos_cobrados' => $pedidosCobrados,
            'ticket_promedio' => $pedidosCobrados > 0 ? round($ventas / $pedidosCobrados, 2) : 0.0,
            'por_canal' => $porCanal,
            'por_metodo' => $porMetodo,
            'top_productos' => $top,
        ]);
    }

    public function alertas()
    {
        $cobro = PedidoConfigService::cobroOficinaActivo();
        $minutos = PedidoConfigService::alertaPorCobrarMin();
        $alertas = [];
        $usados = [];

        if (! filter_var(PedidoConfigService::get('recepcion_activa', true), FILTER_VALIDATE_BOOLEAN)) {
            $alertas[] = [
                'tipo' => 'recepcion_pausada',
                'titulo' => 'Pedidos por internet en pausa',
                'detalle' => 'La página no está recibiendo pedidos. Reactívalos cuando estén listos.',
                'pedido_id' => null,
                'folio' => null,
            ];
        }

        $base = fn () => Pedido::whereNull('archivado_at')->where('estado', '!=', 'cancelado')->whereNull('cobrado_at');

        if ($cobro) {
            $base()->where('estado', 'entregado')->where('estado_pago', '!=', 'pagado')
                ->oldest('entregado_at')->limit(self::MAX_ALERTAS)->get()
                ->each(function (Pedido $p) use (&$alertas, &$usados) {
                    $usados[$p->id] = true;
                    $alertas[] = $this->alertaPedido('entregado_sin_cobrar', 'Entregado y sin cobrar', $p);
                });
        }

        $base()->where('metodo_pago', 'transferencia')->whereNotNull('comprobante_path')
            ->whereNull('pago_validado_at')->where('estado_pago', '!=', 'pagado')
            ->oldest()->limit(self::MAX_ALERTAS)->get()
            ->each(function (Pedido $p) use (&$alertas, &$usados) {
                if (isset($usados[$p->id])) {
                    return;
                }
                $usados[$p->id] = true;
                $alertas[] = $this->alertaPedido('transferencia_sin_validar', 'Transferencia sin validar', $p);
            });

        $base()->whereNotIn('estado', ['entregado'])->where('estado_pago', '!=', 'pagado')
            ->where('created_at', '<', now()->subMinutes($minutos))
            ->oldest()->limit(self::MAX_ALERTAS)->get()
            ->each(function (Pedido $p) use (&$alertas, &$usados, $minutos) {
                if (isset($usados[$p->id])) {
                    return;
                }
                $usados[$p->id] = true;
                $alertas[] = $this->alertaPedido('por_cobrar_demora', "Lleva más de {$minutos} min sin cobrarse", $p);
            });

        return response()->json([
            'data' => array_slice($alertas, 0, self::MAX_ALERTAS),
            'minutos_por_cobrar' => $minutos,
        ]);
    }

    private function alertaPedido(string $tipo, string $titulo, Pedido $p): array
    {
        $quien = $p->mesa ? "Mesa {$p->mesa->numero}" : ($p->cliente_nombre ?: 'Cliente');

        return [
            'tipo' => $tipo,
            'titulo' => $titulo,
            'detalle' => "#{$p->folio} · {$quien} · $".number_format((float) $p->total, 2),
            'pedido_id' => $p->id,
            'folio' => $p->folio,
        ];
    }

    /** @return array{Carbon, Carbon} inicio y fin (zona de México) del rango pedido; por defecto hoy. */
    private function rango(Request $request): array
    {
        $datos = $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
        ]);

        $hoy = Carbon::now(self::TZ);
        $desde = isset($datos['desde']) ? Carbon::parse($datos['desde'], self::TZ)->startOfDay() : $hoy->copy()->startOfDay();
        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta'], self::TZ)->endOfDay() : $desde->copy()->endOfDay();

        if (! isset($datos['desde']) && isset($datos['hasta'])) {
            $desde = $hasta->copy()->startOfDay();
        }
        if ($hasta->lt($desde)) {
            throw ValidationException::withMessages(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
        }
        if ($desde->diffInDays($hasta->copy()->startOfDay()) >= self::MAX_DIAS) {
            throw ValidationException::withMessages(['hasta' => 'El rango máximo es de '.self::MAX_DIAS.' días.']);
        }

        return [$desde, $hasta];
    }
}

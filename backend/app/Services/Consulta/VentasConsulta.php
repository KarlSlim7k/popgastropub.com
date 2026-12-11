<?php

namespace App\Services\Consulta;

use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoItem;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/** Consultas de ventas de solo lectura. Las usan el panel de oficina, el MCP y el resumen diario. */
class VentasConsulta
{
    public const TZ = 'America/Mexico_City';
    public const MAX_DIAS = 31;

    /** @return array{Carbon, Carbon} inicio y fin (zona de México); por defecto, hoy. */
    public static function rango(?string $desde, ?string $hasta): array
    {
        $hoy = Carbon::now(self::TZ);
        $ini = $desde ? Carbon::parse($desde, self::TZ)->startOfDay() : $hoy->copy()->startOfDay();
        $fin = $hasta ? Carbon::parse($hasta, self::TZ)->endOfDay() : $ini->copy()->endOfDay();

        if (! $desde && $hasta) {
            $ini = $fin->copy()->startOfDay();
        }
        if ($fin->lt($ini)) {
            throw ValidationException::withMessages(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
        }
        if ($ini->diffInDays($fin->copy()->startOfDay()) >= self::MAX_DIAS) {
            throw ValidationException::withMessages(['hasta' => 'El rango máximo es de '.self::MAX_DIAS.' días.']);
        }

        return [$ini, $fin];
    }

    /** Ventas cobradas = pagos vigentes registrados en el rango. */
    public function resumen(Carbon $desde, Carbon $hasta): array
    {
        $ini = $desde->copy()->utc();
        $fin = $hasta->copy()->utc();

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

        return [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ventas_cobradas' => $ventas,
            'pedidos_cobrados' => $pedidosCobrados,
            'ticket_promedio' => $pedidosCobrados > 0 ? round($ventas / $pedidosCobrados, 2) : 0.0,
            'por_canal' => $porCanal,
            'por_metodo' => $porMetodo,
            'top_productos' => $top,
        ];
    }

    /** Rango pedido contra el periodo inmediato anterior de la misma duración. */
    public function comparativo(Carbon $desde, Carbon $hasta): array
    {
        $dias = $desde->copy()->startOfDay()->diffInDays($hasta->copy()->startOfDay()) + 1;
        $prevHasta = $desde->copy()->subDay()->endOfDay();
        $prevDesde = $prevHasta->copy()->subDays($dias - 1)->startOfDay();

        $actual = $this->resumen($desde, $hasta);
        $anterior = $this->resumen($prevDesde, $prevHasta);

        $diff = round($actual['ventas_cobradas'] - $anterior['ventas_cobradas'], 2);
        $pct = $anterior['ventas_cobradas'] > 0
            ? round($diff / $anterior['ventas_cobradas'] * 100, 1)
            : null;

        return [
            'actual' => $actual,
            'anterior' => $anterior,
            'diferencia' => $diff,
            'variacion_porcentual' => $pct,
        ];
    }
}

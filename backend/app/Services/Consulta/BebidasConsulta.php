<?php

namespace App\Services\Consulta;

use App\Models\DrinkType;
use App\Models\Mesero;
use App\Models\MeseroPointsLog;
use App\Models\RankingPeriod;
use App\Models\TicketRedeem;
use Carbon\Carbon;

/** Consultas de solo lectura sobre bebidas que puntúan (POP Bar Stars). */
class BebidasConsulta
{
    /** Bebidas aprobadas (las que ya suman puntos) por tipo y por mesero, más lo pendiente de aprobar. */
    public function puntuables(Carbon $desde, Carbon $hasta): array
    {
        $ini = $desde->copy()->utc();
        $fin = $hasta->copy()->utc();
        $etiquetas = DrinkType::pluck('label', 'slug');

        $logs = MeseroPointsLog::query()
            ->whereBetween('created_at', [$ini, $fin])
            ->get(['mesero_id', 'category', 'quantity', 'points', 'status', 'origen']);

        $aprobados = $logs->where('status', 'approved');
        $pendientes = $logs->where('status', 'pending');
        $nombres = Mesero::withTrashed()->pluck('nombre', 'id');

        return [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'bebidas_aprobadas' => (int) $aprobados->sum('quantity'),
            'puntos_otorgados' => (int) $aprobados->sum('points'),
            'por_tipo' => $aprobados->groupBy('category')->map(fn ($g, $slug) => [
                'tipo' => $etiquetas[$slug] ?? $slug,
                'bebidas' => (int) $g->sum('quantity'),
                'puntos' => (int) $g->sum('points'),
            ])->sortByDesc('bebidas')->values(),
            'por_mesero' => $aprobados->groupBy('mesero_id')->map(fn ($g, $id) => [
                'mesero' => $nombres[$id] ?? "Mesero #{$id}",
                'bebidas' => (int) $g->sum('quantity'),
                'puntos' => (int) $g->sum('points'),
            ])->sortByDesc('puntos')->values(),
            'pendientes_de_aprobar' => [
                'ventas' => $pendientes->count(),
                'bebidas' => (int) $pendientes->sum('quantity'),
                'puntos' => (int) $pendientes->sum('points'),
            ],
        ];
    }

    /** Ranking vigente (puntos acumulados) y periodo activo. */
    public function ranking(int $limite = 20): array
    {
        $periodo = RankingPeriod::current();

        return [
            'periodo' => $periodo ? [
                'tipo' => $periodo->type,
                'inicio' => $periodo->start_date?->toDateString(),
                'fin' => $periodo->end_date?->toDateString(),
            ] : null,
            'ranking' => Mesero::where('activo', true)
                ->orderByDesc('puntos')
                ->limit(max(1, min($limite, 50)))
                ->get(['id', 'nombre', 'puntos', 'point_multiplier'])
                ->values()
                ->map(fn (Mesero $m, int $i) => [
                    'posicion' => $i + 1,
                    'mesero' => $m->nombre,
                    'puntos' => (int) $m->puntos,
                    'multiplicador' => (float) $m->point_multiplier,
                ]),
        ];
    }

    /**
     * Quién ya subió ventas/tickets al ranking en el rango y quién no.
     * "Subió" = envió ventas manuales (origen manual) o canjeó tickets con su QR.
     */
    public function ticketsPorMesero(Carbon $desde, Carbon $hasta): array
    {
        $ini = $desde->copy()->utc();
        $fin = $hasta->copy()->utc();

        $manuales = MeseroPointsLog::where('origen', 'manual')
            ->whereBetween('created_at', [$ini, $fin])
            ->selectRaw('mesero_id, count(*) as total, sum(status = "pending") as pendientes, sum(status = "approved") as aprobadas, sum(status = "rejected") as rechazadas')
            ->groupBy('mesero_id')->get()->keyBy('mesero_id');

        $canjes = TicketRedeem::whereNotNull('mesero_id')
            ->whereNotNull('canjeado_at')
            ->whereBetween('canjeado_at', [$ini, $fin])
            ->selectRaw('mesero_id, count(*) as total')
            ->groupBy('mesero_id')->pluck('total', 'mesero_id');

        $filas = Mesero::where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])->map(function (Mesero $m) use ($manuales, $canjes) {
            $man = $manuales->get($m->id);
            $envios = (int) ($man->total ?? 0);
            $tickets = (int) ($canjes[$m->id] ?? 0);

            return [
                'mesero' => $m->nombre,
                'subio' => ($envios + $tickets) > 0,
                'ventas_enviadas' => $envios,
                'pendientes' => (int) ($man->pendientes ?? 0),
                'aprobadas' => (int) ($man->aprobadas ?? 0),
                'rechazadas' => (int) ($man->rechazadas ?? 0),
                'tickets_canjeados' => $tickets,
            ];
        })->values();

        return [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ya_subieron' => $filas->where('subio', true)->values(),
            'no_han_subido' => $filas->where('subio', false)->pluck('mesero')->values(),
        ];
    }

    /** Ventas de meseros esperando aprobación del admin. */
    public function pendientes(int $limite = 50): array
    {
        $nombres = Mesero::withTrashed()->pluck('nombre', 'id');
        $etiquetas = DrinkType::pluck('label', 'slug');

        $ventas = MeseroPointsLog::where('status', 'pending')
            ->orderByDesc('created_at')
            ->limit(max(1, min($limite, 100)))
            ->get(['mesero_id', 'category', 'quantity', 'points', 'origen', 'created_at']);

        return [
            'total' => MeseroPointsLog::where('status', 'pending')->count(),
            'ventas' => $ventas->map(fn ($v) => [
                'mesero' => $nombres[$v->mesero_id] ?? "Mesero #{$v->mesero_id}",
                'tipo' => $etiquetas[$v->category] ?? $v->category,
                'cantidad' => (int) $v->quantity,
                'puntos' => (int) $v->points,
                'origen' => $v->origen,
                'fecha' => $v->created_at?->timezone(VentasConsulta::TZ)->toDateTimeString(),
            ]),
        ];
    }
}

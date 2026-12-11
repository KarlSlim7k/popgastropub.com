<?php

namespace App\Services\Consulta;

use App\Models\MeseroPointsLog;
use App\Models\Pedido;
use App\Models\TicketRedeem;
use Carbon\Carbon;

/** "¿Cómo vamos hoy?": cifras clave del día en un solo arreglo. */
class ResumenDiaConsulta
{
    public function __construct(
        private readonly VentasConsulta $ventas = new VentasConsulta(),
        private readonly BebidasConsulta $bebidas = new BebidasConsulta(),
    ) {
    }

    public function dia(?Carbon $fecha = null): array
    {
        $fecha = ($fecha ?? Carbon::now(VentasConsulta::TZ))->copy();
        $desde = $fecha->copy()->startOfDay();
        $hasta = $fecha->copy()->endOfDay();
        $ini = $desde->copy()->utc();
        $fin = $hasta->copy()->utc();

        $v = $this->ventas->resumen($desde, $hasta);
        $b = $this->bebidas->puntuables($desde, $hasta);

        $base = fn () => Pedido::whereNull('archivado_at')->where('estado', '!=', 'cancelado');

        return [
            'fecha' => $desde->toDateString(),
            'ventas_cobradas' => $v['ventas_cobradas'],
            'pedidos_cobrados' => $v['pedidos_cobrados'],
            'ticket_promedio' => $v['ticket_promedio'],
            'por_metodo' => $v['por_metodo'],
            'por_canal' => $v['por_canal'],
            'top_productos' => $v['top_productos'],
            'pedidos_por_estado' => Pedido::whereBetween('created_at', [$ini, $fin])
                ->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado'),
            'por_cobrar' => $base()->whereNull('cobrado_at')->where('estado_pago', '!=', 'pagado')->count(),
            'transferencias_sin_validar' => $base()->where('metodo_pago', 'transferencia')
                ->whereNotNull('comprobante_path')->whereNull('pago_validado_at')
                ->where('estado_pago', '!=', 'pagado')->count(),
            'bebidas_que_puntuan' => [
                'aprobadas' => $b['bebidas_aprobadas'],
                'puntos' => $b['puntos_otorgados'],
                'pendientes_de_aprobar' => $b['pendientes_de_aprobar']['ventas'],
            ],
            'tickets_subidos' => [
                'ventas_manuales_al_ranking' => MeseroPointsLog::where('origen', 'manual')->whereBetween('created_at', [$ini, $fin])->count(),
                'tickets_canjeados' => TicketRedeem::whereNotNull('canjeado_at')->whereBetween('canjeado_at', [$ini, $fin])->count(),
            ],
        ];
    }
}

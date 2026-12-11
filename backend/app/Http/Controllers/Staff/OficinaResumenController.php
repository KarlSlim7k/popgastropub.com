<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\Consulta\VentasConsulta;
use App\Services\PedidoConfigService;
use Illuminate\Http\Request;

/** Panel de oficina: resumen estratégico y alertas. Solo lectura. */
class OficinaResumenController extends Controller
{
    private const MAX_ALERTAS = 5;

    public function resumen(Request $request)
    {
        [$desde, $hasta] = $this->rango($request);

        return response()->json((new VentasConsulta())->resumen($desde, $hasta));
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

    /** @return array{\Carbon\Carbon, \Carbon\Carbon} inicio y fin (zona de México) del rango pedido; por defecto hoy. */
    private function rango(Request $request): array
    {
        $datos = $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
        ]);

        return VentasConsulta::rango($datos['desde'] ?? null, $datos['hasta'] ?? null);
    }
}

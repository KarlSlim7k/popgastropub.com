<?php

namespace App\Services\Consulta;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Reserva;
use App\Services\KdsService;
use App\Services\PedidoConfigService;
use App\Services\RestaurantScheduleService;
use Carbon\Carbon;

/** Consultas de solo lectura de la operación local del día. Sin datos personales de clientes. */
class OperacionConsulta
{
    public const ESTACIONES = ['cocina', 'barra', 'barra2'];

    public function pedidosActivos(int $limite = 30): array
    {
        $base = fn () => Pedido::whereNull('archivado_at')->whereNotIn('estado', ['cancelado', 'entregado']);

        $pedidos = $base()->with('mesa')->oldest()->limit(max(1, min($limite, 60)))->get();

        return [
            'total_activos' => $base()->count(),
            'por_estado' => $base()->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado'),
            'pedidos' => $pedidos->map(fn (Pedido $p) => [
                'folio' => $p->folio,
                'estado' => $p->estado,
                'canal' => $p->canal_origen,
                'tipo_entrega' => $p->tipo_entrega,
                'mesa' => $p->mesa?->numero,
                'total' => (float) $p->total,
                'estado_pago' => $p->estado_pago,
                'minutos_abierto' => (int) $p->created_at->diffInMinutes(now()),
            ]),
        ];
    }

    /** Carga de cada estación y qué tan viejo es su pedido más antiguo. */
    public function estaciones(): array
    {
        $salida = [];
        foreach (self::ESTACIONES as $estacion) {
            $pedidos = KdsService::listar($estacion);
            $items = $pedidos->flatMap(fn (Pedido $p) => $p->itemsRelation);
            $pendientes = $items->where('estado', '!=', 'listo');
            $masViejo = $pedidos->filter(fn (Pedido $p) => $p->itemsRelation->where('estado', '!=', 'listo')->isNotEmpty())
                ->map(fn (Pedido $p) => $p->confirmado_at ?? $p->created_at)->filter()->min();

            $salida[$estacion] = [
                'pedidos' => $pedidos->count(),
                'items_pendientes' => (int) $pendientes->sum('cantidad'),
                'items_listos_visibles' => (int) $items->where('estado', 'listo')->sum('cantidad'),
                'minutos_del_mas_antiguo' => $masViejo ? (int) Carbon::parse($masViejo)->diffInMinutes(now()) : null,
            ];
        }

        return $salida;
    }

    public function agotados(): array
    {
        $lista = Producto::where('disponible', false)->orderBy('categoria')->orderBy('nombre')
            ->get(['nombre', 'categoria', 'estacion']);

        return ['total' => $lista->count(), 'productos' => $lista->map(fn ($p) => [
            'nombre' => $p->nombre, 'categoria' => $p->categoria, 'estacion' => $p->estacion,
        ])];
    }

    /** Reservaciones de una fecha. Solo nombre de pila y datos del servicio, sin teléfono ni correo. */
    public function reservaciones(?string $fecha = null): array
    {
        $dia = $fecha ? Carbon::parse($fecha, VentasConsulta::TZ) : Carbon::now(VentasConsulta::TZ);

        $lista = Reserva::with('mesa')->whereDate('fecha', $dia->toDateString())
            ->orderBy('hora')->limit(100)->get();

        return [
            'fecha' => $dia->toDateString(),
            'total' => $lista->count(),
            'personas' => (int) $lista->whereNotIn('estado', ['cancelada', 'no_show'])->sum('personas'),
            'reservaciones' => $lista->map(fn (Reserva $r) => [
                'nombre' => strtok((string) $r->nombre, ' ') ?: 'Cliente',
                'hora' => substr((string) $r->hora, 0, 5),
                'personas' => (int) $r->personas,
                'mesa' => $r->mesa?->numero,
                'estado' => $r->estado,
            ]),
        ];
    }

    /** ¿Está abierto y recibiendo pedidos? Más las banderas operativas. */
    public function estadoLocal(): array
    {
        $e = RestaurantScheduleService::statusNow();

        return [
            'abierto_ahora' => $e['abierto_ahora'],
            'recepcion_activa' => $e['recepcion_activa'],
            'disponible_para_pedir' => $e['disponible_para_pedir'],
            'mensaje' => $e['mensaje_estado'],
            'horario_hoy' => $e['horario_hoy'],
            'cobro_en_oficina' => PedidoConfigService::cobroOficinaActivo(),
            'atribucion_bebidas' => PedidoConfigService::atribucionBebidasActiva(),
        ];
    }
}

<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PedidoComanda;
use App\Models\PedidoItem;
use Illuminate\Support\Facades\DB;

/** Comandas de cocina y barra (58 mm): contenido sin precios y marcas de impresión. */
class ComandaService
{
    public const ESTADOS_IMPRIMIBLES = ['confirmado', 'en_preparacion', 'listo'];

    /** Al encender la bandera no se imprime de golpe lo viejo que siga abierto. */
    private const HORAS_AUTO = 3;

    private const MAX_POR_PETICION = 10;

    /**
     * Contenido de una comanda. Sin ronda trae todo lo de la estación (reimpresión).
     * Nunca incluye precios; "paga con" solo va en domicilio, para llevar el cambio.
     */
    public static function datos(Pedido $pedido, string $estacion, ?int $ronda = null): ?array
    {
        $pedido->loadMissing(['itemsRelation', 'mesa', 'mesero', 'capturadoPor']);

        $items = $pedido->itemsRelation
            ->where('estacion', $estacion)
            ->when($ronda !== null, fn ($c) => $c->where('ronda', $ronda))
            ->sortBy('id')->values();

        if ($items->isEmpty()) {
            return null;
        }

        $adicional = $ronda !== null && $ronda > 1;
        $domicilio = $pedido->tipo_entrega === 'domicilio';

        return [
            'id' => $pedido->id,
            'folio' => $pedido->folio,
            'estacion' => $estacion,
            'ronda' => $ronda,
            'adicional' => $adicional,
            'canal_origen' => $pedido->canal_origen,
            'tipo_entrega' => $pedido->tipo_entrega,
            'mesa' => $pedido->mesa ? ['id' => $pedido->mesa->id, 'nombre' => "Mesa {$pedido->mesa->numero}"] : null,
            'mesero' => $pedido->mesero?->nombre,
            'capturo' => $pedido->mesero ? null : $pedido->capturadoPor?->name,
            'created_at' => ($adicional ? $items->first()->created_at : $pedido->created_at)?->toIso8601String(),
            'notas' => $pedido->notas,
            'entrega' => $domicilio ? [
                'cliente' => $pedido->cliente_nombre,
                'telefono' => $pedido->cliente_telefono,
                'direccion' => implode(', ', array_filter([$pedido->direccion_calle, $pedido->direccion_colonia])),
                'referencias' => $pedido->direccion_referencias,
                'zona' => $pedido->zona_nombre,
                'metodo_pago' => $pedido->metodo_pago,
                'paga_con' => $pedido->pago_con !== null ? (float) $pedido->pago_con : null,
            ] : null,
            'items' => $items->map(fn (PedidoItem $i) => [
                'id' => $i->id,
                'cantidad' => $i->cantidad,
                'nombre' => $i->nombre_snapshot,
                'opciones' => self::opciones($i),
                'notas' => $i->notas_item,
            ])->all(),
        ];
    }

    /** @return list<string> "Grupo: Opción", sin importes. */
    public static function opciones(PedidoItem $item): array
    {
        return array_values(array_map(function (array $o) {
            $grupo = $o['nombre_grupo'] ?? $o['group_name'] ?? '';

            return ($grupo ? "{$grupo}: " : '') . ($o['nombre_opcion'] ?? $o['name'] ?? '');
        }, is_array($item->opciones_seleccionadas) ? $item->opciones_seleccionadas : []));
    }

    /** Estado de cada comanda del pedido, para los botones del tablero. */
    public static function estado(Pedido $pedido): array
    {
        $marcas = $pedido->comandas->keyBy(fn (PedidoComanda $c) => "{$c->estacion}-{$c->ronda}");

        return $pedido->itemsRelation
            ->map(fn (PedidoItem $i) => ['estacion' => $i->estacion, 'ronda' => (int) $i->ronda])
            ->unique(fn (array $c) => "{$c['estacion']}-{$c['ronda']}")
            ->sortBy([['ronda', 'asc'], ['estacion', 'desc']])
            ->map(fn (array $c) => $c + [
                'impresa_at' => $marcas->get("{$c['estacion']}-{$c['ronda']}")?->impresa_at?->toIso8601String(),
            ])
            ->values()->all();
    }

    /** Registra una impresión manual. Sin ronda marca todas las de la estación. */
    public static function marcar(Pedido $pedido, string $estacion, ?int $ronda = null): void
    {
        $rondas = $pedido->itemsRelation()->where('estacion', $estacion)
            ->when($ronda !== null, fn ($q) => $q->where('ronda', $ronda))
            ->distinct()->pluck('ronda');

        foreach ($rondas as $r) {
            $clave = self::asegurarMarca($pedido->id, $estacion, (int) $r);
            PedidoComanda::where($clave)->whereNull('impresa_at')->update(['impresa_at' => now()]);
            PedidoComanda::where($clave)->increment('impresiones');
        }

        PedidoVersion::bump();
    }

    /**
     * Reclama las comandas sin imprimir. El UPDATE condicionado a impresa_at NULL es
     * atómico: aunque pregunten varias pestañas, solo una recibe cada comanda.
     */
    public static function reclamarAutomaticas(): array
    {
        if (! PedidoConfigService::comandasAutoActivas()) {
            return [];
        }

        $corte = now()->subHours(self::HORAS_AUTO);

        $pendientes = PedidoItem::query()
            ->join('pedidos', 'pedidos.id', '=', 'pedido_items.pedido_id')
            ->leftJoin('pedido_comandas as c', fn ($j) => $j
                ->on('c.pedido_id', '=', 'pedido_items.pedido_id')
                ->on('c.estacion', '=', 'pedido_items.estacion')
                ->on('c.ronda', '=', 'pedido_items.ronda'))
            ->whereNull('c.impresa_at')
            ->whereIn('pedidos.estado', self::ESTADOS_IMPRIMIBLES)
            ->whereNull('pedidos.archivado_at')
            ->where(fn ($q) => $q->where('pedido_items.created_at', '>=', $corte)
                ->orWhere('pedidos.confirmado_at', '>=', $corte))
            ->select('pedido_items.pedido_id', 'pedido_items.estacion', 'pedido_items.ronda')
            ->distinct()
            ->orderBy('pedido_items.pedido_id')->orderBy('pedido_items.ronda')
            ->limit(self::MAX_POR_PETICION)
            ->toBase()->get();

        $reclamadas = [];
        foreach ($pendientes as $p) {
            $gano = DB::transaction(function () use ($p) {
                $clave = self::asegurarMarca((int) $p->pedido_id, $p->estacion, (int) $p->ronda);

                return PedidoComanda::where($clave)->whereNull('impresa_at')
                    ->update(['impresa_at' => now(), 'impresiones' => 1]) === 1;
            });

            if ($gano) {
                $reclamadas[] = self::datos(Pedido::findOrFail($p->pedido_id), $p->estacion, (int) $p->ronda);
            }
        }

        if ($reclamadas !== []) {
            PedidoVersion::bump();
        }

        return array_values(array_filter($reclamadas));
    }

    private static function asegurarMarca(int $pedidoId, string $estacion, int $ronda): array
    {
        $clave = ['pedido_id' => $pedidoId, 'estacion' => $estacion, 'ronda' => $ronda];
        PedidoComanda::query()->insertOrIgnore($clave + ['created_at' => now(), 'updated_at' => now()]);

        return $clave;
    }
}

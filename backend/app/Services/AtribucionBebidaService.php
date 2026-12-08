<?php

namespace App\Services;

use App\Models\DrinkType;
use App\Models\Mesero;
use App\Models\MeseroPointsLog;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * F6: convierte las bebidas de un pedido cobrado en ventas pendientes de Bar Stars.
 * Nunca suma puntos directo: el admin aprueba con MeseroSaleApprovalService.
 */
class AtribucionBebidaService
{
    /** @return int Logs creados en esta llamada (0 si la bandera está apagada o ya estaban). */
    public function atribuir(Pedido $pedido): int
    {
        if (! PedidoConfigService::atribucionBebidasActiva()) {
            return 0;
        }

        $tipos = DrinkType::active()->pluck('points', 'slug');
        $items = $pedido->itemsRelation()->with('producto')->get();
        $creados = 0;

        foreach ($items as $item) {
            $tipo = $this->tipoDeBebida($item, $tipos);
            $meseroId = $item->mesero_id ?? $pedido->mesero_id;
            if ($tipo === null || $meseroId === null) {
                continue;
            }

            $mesero = Mesero::find($meseroId);
            if (! $mesero) {
                continue;
            }

            if ($this->crearLog($item, $mesero, $tipo, (int) $tipos[$tipo], $pedido)) {
                $creados++;
            }
        }

        return $creados;
    }

    /** Un pedido cancelado después del cobro deja de contar: lo pendiente se rechaza, lo aprobado no se toca. */
    public function rechazarPendientes(Pedido $pedido, User $user): int
    {
        $itemIds = $pedido->itemsRelation()->pluck('id');
        if ($itemIds->isEmpty()) {
            return 0;
        }

        return MeseroPointsLog::whereIn('pedido_item_id', $itemIds)
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);
    }

    /**
     * Asigna el mesero al pedido completo (y a todos sus ítems) o a un solo ítem.
     * Los logs pendientes siguen al ítem; los aprobados no se tocan.
     *
     * @return array{logs_actualizados: int, logs_aprobados: int}
     */
    public function asignar(Pedido $pedido, ?PedidoItem $item, ?Mesero $mesero): array
    {
        return DB::transaction(function () use ($pedido, $item, $mesero) {
            if ($item === null) {
                $pedido->update(['mesero_id' => $mesero?->id]);
                $pedido->itemsRelation()->update(['mesero_id' => $mesero?->id]);
                $itemIds = $pedido->itemsRelation()->pluck('id');
            } else {
                $item->update(['mesero_id' => $mesero?->id]);
                $itemIds = collect([$item->id]);
            }

            $actualizados = 0;
            if ($mesero !== null) {
                $pendientes = MeseroPointsLog::whereIn('pedido_item_id', $itemIds)
                    ->where('status', 'pending')->lockForUpdate()->get();

                $multiplicador = RankingPuntos::multiplicador($mesero);
                $tipos = DrinkType::pluck('points', 'slug');

                foreach ($pendientes as $log) {
                    $log->update([
                        'mesero_id' => $mesero->id,
                        'multiplier' => $multiplicador,
                        'points' => RankingPuntos::calcular((int) ($tipos[$log->category] ?? 0), (int) $log->quantity, $multiplicador),
                    ]);
                    $actualizados++;
                }
            }

            $aprobados = MeseroPointsLog::whereIn('pedido_item_id', $itemIds)->where('status', 'approved')->count();

            return ['logs_actualizados' => $actualizados, 'logs_aprobados' => $aprobados];
        });
    }

    /**
     * Slug de DrinkType activo de la bebida, o null si el ítem no cuenta para Bar Stars.
     *
     * Manda el tipo de las opciones elegidas (copiado al pedido, p. ej. "Jarra" = pitcher); si
     * varias opciones traen tipo, gana la de más puntos, porque el ítem genera una sola venta.
     * Sin tipo válido en las opciones, se usa el del producto. Tipos inactivos o borrados se ignoran.
     *
     * @param  \Illuminate\Support\Collection<string, int>  $tipos  slug => puntos de los tipos activos
     */
    private function tipoDeBebida(PedidoItem $item, \Illuminate\Support\Collection $tipos): ?string
    {
        $categoria = $item->categoria_snapshot ?: $item->producto?->categoria;
        if (! $categoria || ! Producto::esBebidaBarStars($categoria)) {
            return null;
        }

        $deOpciones = collect(is_array($item->opciones_seleccionadas) ? $item->opciones_seleccionadas : [])
            ->pluck('bar_type')
            ->filter(fn ($slug) => is_string($slug) && $tipos->has($slug))
            ->unique()
            ->sortByDesc(fn ($slug) => (int) $tipos[$slug])
            ->first();
        if ($deOpciones !== null) {
            return $deOpciones;
        }

        $barType = $item->producto?->bar_type;

        return $barType && $tipos->has($barType) ? $barType : null;
    }

    private function crearLog(PedidoItem $item, Mesero $mesero, string $tipo, int $puntosPorUnidad, Pedido $pedido): bool
    {
        $multiplicador = RankingPuntos::multiplicador($mesero);

        try {
            $log = MeseroPointsLog::firstOrCreate(
                ['pedido_item_id' => $item->id],
                [
                    'mesero_id' => $mesero->id,
                    'category' => $tipo,
                    'quantity' => (int) $item->cantidad,
                    'points' => RankingPuntos::calcular($puntosPorUnidad, (int) $item->cantidad, $multiplicador),
                    'multiplier' => $multiplicador,
                    'status' => 'pending',
                    'origen' => 'pedido',
                    'description' => "Pedido {$pedido->folio}",
                ]
            );
        } catch (QueryException) {
            // Dos cobros simultáneos: el índice único dejó pasar solo uno.
            return false;
        }

        return $log->wasRecentlyCreated;
    }
}

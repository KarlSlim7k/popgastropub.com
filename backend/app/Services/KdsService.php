<?php

namespace App\Services;

use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\PedidoStatusLog;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KdsService
{
    public const ESTADOS_PEDIDO_VISIBLES = ['confirmado', 'en_preparacion', 'listo'];

    /** Los ítems listos siguen a la vista un rato, para entregar y deshacer. */
    private const MINUTOS_LISTO_VISIBLE = 90;

    public static function estacionDelUsuario(User $user, string $estacion): bool
    {
        return $user->hasPermission('kds.' . $estacion);
    }

    /**
     * Ítems de la estación agrupados por pedido (el más antiguo primero).
     *
     * @return Collection<int, Pedido> con la relación itemsRelation filtrada a la estación
     */
    public static function listar(string $estacion): Collection
    {
        $corte = now()->subMinutes(self::MINUTOS_LISTO_VISIBLE);

        $pedidos = Pedido::query()
            ->with(['mesa', 'itemsRelation' => fn ($q) => $q->where('estacion', $estacion)->orderBy('id')])
            ->whereIn('estado', self::ESTADOS_PEDIDO_VISIBLES)
            ->whereNull('archivado_at')
            ->whereHas('itemsRelation', fn ($q) => $q->where('estacion', $estacion))
            ->orderBy('confirmado_at')
            ->orderBy('id')
            ->get();

        return $pedidos->each(function (Pedido $pedido) use ($corte) {
            $pedido->setRelation('itemsRelation', $pedido->itemsRelation->filter(
                fn (PedidoItem $i) => $i->estado !== 'listo' || $i->listo_at === null || $i->listo_at->gte($corte)
            )->values());
        })->filter(fn (Pedido $p) => $p->itemsRelation->isNotEmpty())->values();
    }

    /**
     * Mueve un ítem un paso (adelante o atrás) y sincroniza el estado del pedido,
     * todo con el pedido bloqueado.
     *
     * @return array{item: PedidoItem, pedido: Pedido, pedido_cambio: bool}
     */
    public static function cambiarEstado(int $itemId, string $estado, User $user): array
    {
        $resultado = DB::transaction(function () use ($itemId, $estado, $user) {
            $pedidoId = PedidoItem::whereKey($itemId)->value('pedido_id');
            abort_if($pedidoId === null, 404);

            // Mismo orden de bloqueo que PedidoStatusService: primero el pedido.
            $pedido = Pedido::whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            $item = PedidoItem::whereKey($itemId)->lockForUpdate()->firstOrFail();

            if (! self::estacionDelUsuario($user, $item->estacion)) {
                abort(403, 'Este ítem no es de tu estación.');
            }

            if (! in_array($pedido->estado, self::ESTADOS_PEDIDO_VISIBLES, true) || $pedido->archivado_at) {
                throw ValidationException::withMessages(['estado' => ['El pedido ya no está en preparación.']]);
            }

            $orden = PedidoItem::ESTADOS_KDS;
            $actual = array_search($item->estado, $orden, true);
            $nuevo = array_search($estado, $orden, true);
            if ($nuevo === false || $actual === false) {
                throw ValidationException::withMessages(['estado' => ['Estado inválido.']]);
            }
            if ($nuevo === $actual) {
                return ['item' => $item, 'pedido' => $pedido, 'pedido_cambio' => false];
            }
            if (abs($nuevo - $actual) !== 1) {
                throw ValidationException::withMessages(['estado' => ['Solo se puede avanzar o retroceder un paso.']]);
            }

            $item->update([
                'estado' => $estado,
                'listo_at' => $estado === 'listo' ? now() : null,
            ]);

            $cambio = self::sincronizarPedido($pedido, $user);

            return ['item' => $item->fresh(), 'pedido' => $pedido->fresh(), 'pedido_cambio' => $cambio];
        });

        if ($resultado['pedido_cambio']) {
            // Fuera de la transacción: el aviso solo sale si el cambio quedó guardado.
            PedidoNotificationService::notifyStatusChange($resultado['pedido']);
        }

        return $resultado;
    }

    /** 86: solo productos cuya categoría pertenece a la estación del usuario. */
    public static function alternarAgotado(int $productoId, string $estacion, bool $agotado): Producto
    {
        $producto = Producto::findOrFail($productoId);
        if (self::estacionDeProducto($producto) !== $estacion) {
            abort(403, 'Este producto no es de tu estación.');
        }
        $producto->update(['disponible' => ! $agotado]);

        return $producto;
    }

    /** @return Collection<int, Producto> */
    public static function productos(string $estacion): Collection
    {
        $categorias = self::estacionesPorCategoria();

        return Producto::orderBy('categoria')->orderBy('nombre')
            ->get(['id', 'nombre', 'categoria', 'disponible', 'estacion', 'bar_type'])
            ->filter(fn (Producto $p) => self::resolverEstacion($p, $categorias) === $estacion)
            ->values();
    }

    public static function estacionDeProducto(Producto $producto): string
    {
        return self::resolverEstacion($producto, self::estacionesPorCategoria());
    }

    /**
     * Estación de cada producto, por id. Un solo par de consultas para todo el pedido.
     *
     * @param  array<int>  $productoIds
     * @return array<int, string>
     */
    public static function estacionesDeProductos(array $productoIds): array
    {
        $categorias = self::estacionesPorCategoria();

        return Producto::withTrashed()->whereIn('id', array_filter(array_unique($productoIds)))
            ->get(['id', 'categoria', 'estacion', 'bar_type'])
            ->mapWithKeys(fn (Producto $p) => [$p->id => self::resolverEstacion($p, $categorias)])
            ->all();
    }

    /**
     * Orden de precedencia:
     * 1. La estación fijada a mano en el producto (bebidas dentro de categorías de comida, p. ej. "Productos Nuevos").
     * 2. Un producto con tipo de bebida (bar_type) va a barra.
     * 3. La estación de su categoría.
     * 4. Cocina.
     *
     * @param  array<string, string>  $categorias
     */
    private static function resolverEstacion(Producto $producto, array $categorias): string
    {
        if (in_array($producto->estacion, PedidoItem::ESTACIONES, true)) {
            return $producto->estacion;
        }
        if (! empty($producto->bar_type)) {
            return 'barra';
        }

        $deCategoria = $categorias[$producto->categoria] ?? 'cocina';

        return in_array($deCategoria, PedidoItem::ESTACIONES, true) ? $deCategoria : 'cocina';
    }

    /** @return array<string, string> nombre de categoría => estación */
    private static function estacionesPorCategoria(): array
    {
        return MenuCategoria::pluck('estacion', 'nombre')->all();
    }

    /** @return bool true si el estado del pedido cambió */
    private static function sincronizarPedido(Pedido $pedido, User $user): bool
    {
        $items = PedidoItem::where('pedido_id', $pedido->id)->get();
        $hayEnCurso = $items->contains(fn ($i) => $i->estado !== 'pendiente');
        $itemsCocina = $items->where('estacion', 'cocina');
        // Barra opera con comanda impresa (KDS solo apoyo visual); si hay ítems de cocina,
        // cocina marca el paso a 'listo'. Si el pedido es solo de bebidas, evalúa todos.
        $itemsRequeridos = $itemsCocina->isNotEmpty() ? $itemsCocina : $items;
        $todosListos = $itemsRequeridos->isNotEmpty() && $itemsRequeridos->every(fn ($i) => $i->estado === 'listo');
        $cambio = false;

        if ($todosListos) {
            if ($pedido->estado === 'confirmado') {
                PedidoStatusService::cambiar($pedido->id, ['estado' => 'en_preparacion'], $user);
                $cambio = true;
            }
            if ($pedido->fresh()->estado !== 'listo') {
                PedidoStatusService::cambiar($pedido->id, ['estado' => 'listo'], $user);
                $cambio = true;
            }

            return $cambio;
        }

        if ($pedido->estado === 'listo') {
            // Deshacer o ítem nuevo en curso: el pedido vuelve a preparación.
            $pedido->update(['estado' => 'en_preparacion', 'listo_at' => null]);
            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => $user->id,
                'from_status' => 'listo',
                'to_status' => 'en_preparacion',
                'comentario' => 'Regresó a preparación desde el KDS.',
            ]);

            return true;
        }

        if ($hayEnCurso && $pedido->estado === 'confirmado') {
            PedidoStatusService::cambiar($pedido->id, ['estado' => 'en_preparacion'], $user);

            return true;
        }

        return false;
    }
}

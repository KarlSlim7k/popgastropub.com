<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePedidoPersonalRequest;
use App\Http\Resources\PedidoResource;
use App\Models\MenuCategoria;
use App\Models\Mesa;
use App\Models\Mesero;
use App\Models\Pedido;
use App\Models\Producto;
use App\Services\MeseroProfileService;
use App\Services\PedidoConfigService;
use App\Services\PedidoCreator;
use App\Services\PedidoItemsService;
use App\Services\PedidoNotificationService;
use App\Services\PedidoPricingService;
use App\Services\PedidoStatusService;
use App\Services\RestaurantScheduleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Captura de pedidos por personal (oficina, mesero y admin). */
class StaffCapturaController extends Controller
{
    private const RELACIONES = ['itemsRelation', 'statusLogs', 'mesa', 'mesero'];

    public function catalogo()
    {
        if ($apagada = $this->capturaApagada()) {
            return $apagada;
        }

        $inactivas = MenuCategoria::where('activa', false)->pluck('nombre')->all();

        $productos = Producto::where('disponible', true)
            ->where('categoria', '!=', 'JUEGOS')
            ->whereNotIn('categoria', $inactivas)
            ->orderBy('orden_categoria')
            ->orderBy('nombre')
            ->get();

        $orden = MenuCategoria::orderBy('orden')->pluck('nombre')->all();
        $categorias = $productos->pluck('categoria')->unique()
            ->sortBy(fn ($nombre) => ($i = array_search($nombre, $orden, true)) === false ? PHP_INT_MAX : $i)
            ->values()
            ->map(fn ($nombre, $i) => ['id' => $i + 1, 'nombre' => $nombre, 'slug' => Str::slug($nombre)]);

        $horario = RestaurantScheduleService::statusNow();

        return response()->json([
            'categorias' => $categorias,
            'productos' => $productos->map(fn (Producto $p) => PedidoPricingService::catalogoItem($p))->values(),
            'mesas' => Mesa::activa()->orderBy('numero')->get()
                ->map(fn (Mesa $mesa) => ['id' => $mesa->id, 'nombre' => "Mesa {$mesa->numero}"]),
            'meseros' => Mesero::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'abierto_ahora' => $horario['abierto_ahora'],
            'mensaje_estado' => $horario['abierto_ahora'] ? null : $horario['mensaje_estado'],
        ]);
    }

    public function store(StorePedidoPersonalRequest $request)
    {
        $datos = $request->validated();
        $user = $request->user();

        // Antes que el horario: un reintento tras el cierre debe devolver el pedido ya creado.
        if ($existente = Pedido::where('idempotency_key', $datos['idempotency_key'])->first()) {
            return $this->respuesta($existente, 200);
        }

        if ($rechazo = $this->capturaApagada() ?? $this->fueraDeHorario()) {
            return $rechazo;
        }

        if ($user->role === 'mesero') {
            $datos['mesero_id'] = MeseroProfileService::ensure($user)->id;
        }
        if ($datos['tipo_entrega'] === 'mesa' && empty($datos['cliente_nombre'])) {
            $datos['cliente_nombre'] = 'Mesa ' . Mesa::findOrFail($datos['mesa_id'])->numero;
        }
        $datos['metodo_pago'] = 'efectivo';

        $pricing = PedidoPricingService::calculate(
            $datos['items'],
            $datos['tipo_entrega'],
            $datos['zona_id'] ?? null,
            $datos['metodo_pago'],
            null,
            interno: true
        );

        try {
            $pedido = PedidoCreator::create($datos, $pricing, null, capturadoPor: $user)['pedido'];
        } catch (QueryException $exception) {
            // Dos envíos simultáneos: el índice único dejó pasar solo uno.
            $existente = Pedido::where('idempotency_key', $datos['idempotency_key'])->first();
            if (! $existente) {
                throw $exception;
            }

            return $this->respuesta($existente, 200);
        }

        PedidoNotificationService::notifyNewOrder($pedido);

        return $this->respuesta($pedido, 201);
    }

    public function agregarItems(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        $user = $request->user();

        if ($user->role === 'mesero' && ! $this->esDelMesero($pedido, $user->id)) {
            return response()->json(['message' => 'Solo puedes agregar productos a pedidos que capturaste o tienes asignados.'], 403);
        }

        $datos = $request->validate(StorePedidoPersonalRequest::itemRules());

        if ($rechazo = $this->capturaApagada() ?? $this->fueraDeHorario()) {
            return $rechazo;
        }

        $pedido = PedidoItemsService::agregar($pedido->id, $datos['items'], $user);

        return response()->json([
            'message' => 'Productos agregados.',
            'pedido' => new PedidoResource($pedido->load(self::RELACIONES)),
        ]);
    }

    /** Estado en vivo para la pantalla final de captura (el mesero solo ve los suyos). */
    public function estado(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        if ($rechazo = $this->soloPropios($request, $pedido)) {
            return $rechazo;
        }

        return response()->json(['pedido' => $this->estadoLigero($pedido)]);
    }

    /** Marca entregado desde la captura; las reglas de transición siguen en PedidoStatusService. */
    public function entregado(Request $request, int $id)
    {
        $pedido = Pedido::findOrFail($id);
        if ($rechazo = $this->soloPropios($request, $pedido)) {
            return $rechazo;
        }

        ['pedido' => $pedido, 'cambiado' => $cambiado] = PedidoStatusService::cambiar($id, ['estado' => 'entregado'], $request->user());

        if ($cambiado) {
            PedidoNotificationService::notifyStatusChange($pedido->fresh());
        }

        return response()->json(['pedido' => $this->estadoLigero($pedido->fresh())]);
    }

    private function soloPropios(Request $request, Pedido $pedido)
    {
        $user = $request->user();
        if ($user->role === 'mesero' && ! $this->esDelMesero($pedido, $user->id)) {
            return response()->json(['message' => 'Solo puedes ver pedidos que capturaste o tienes asignados.'], 403);
        }

        return null;
    }

    private function estadoLigero(Pedido $pedido): array
    {
        return [
            'id' => $pedido->id,
            'folio' => $pedido->folio,
            'estado' => $pedido->estado,
            'entregado_at' => $pedido->entregado_at?->toIso8601String(),
        ];
    }

    private function esDelMesero(Pedido $pedido, int $userId): bool
    {
        if ((int) $pedido->capturado_por_user_id === $userId) {
            return true;
        }

        return $pedido->mesero_id !== null
            && Mesero::where('user_id', $userId)->whereKey($pedido->mesero_id)->exists();
    }

    private function capturaApagada()
    {
        if (filter_var(PedidoConfigService::getGroup()['captura_personal'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return response()->json(['message' => 'La captura de pedidos por personal está desactivada.'], 422);
    }

    /** La pausa de la web no aplica aquí: solo el horario (martes incluido). */
    private function fueraDeHorario()
    {
        $horario = RestaurantScheduleService::statusNow();
        if ($horario['abierto_ahora']) {
            return null;
        }

        return response()->json(['message' => $horario['mensaje_estado']], 422);
    }

    private function respuesta(Pedido $pedido, int $status)
    {
        $pedido->load(self::RELACIONES);

        return response()->json([
            'message' => $status === 201 ? 'Pedido creado exitosamente.' : 'El pedido ya había sido registrado.',
            'pedido' => new PedidoResource($pedido),
            // En mesa los puntos van por el QR del ticket de consumo: no hay enlace.
            'tracking_url' => $pedido->tipo_entrega === 'mesa' ? null : $pedido->trackingUrl(),
        ], $status);
    }
}

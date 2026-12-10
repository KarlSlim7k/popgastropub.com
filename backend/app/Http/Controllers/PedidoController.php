<?php

namespace App\Http\Controllers;

use App\Http\Resources\PedidoResource;
use App\Models\Factura;
use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Services\LoyaltyConfig;
use App\Services\PedidoConfigService;
use App\Services\PedidoCreator;
use App\Services\PedidoNotificationService;
use App\Services\PedidoPricingService;
use App\Services\RestaurantScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PedidoController extends Controller
{
    public function catalogo()
    {
        $categorias = MenuCategoria::where('activa', true)
            ->where('visible_en_linea', true)
            ->orderBy('orden')
            ->get();

        $hiddenCategoryNames = MenuCategoria::where(function ($q) {
            $q->where('activa', false)->orWhere('visible_en_linea', false);
        })->pluck('nombre')->all();

        $productosQuery = Producto::onlineOrderable()
            ->orderBy('orden_categoria')
            ->orderBy('nombre');

        if (! empty($hiddenCategoryNames)) {
            $productosQuery->whereNotIn('categoria', $hiddenCategoryNames);
        }

        $productos = $productosQuery->get()->map(fn (Producto $p) => PedidoPricingService::catalogoItem($p));

        if ($categorias->isEmpty()) {
            $categorias = $productos->pluck('categoria')->unique()->values()->map(function ($nombre, $idx) {
                return [
                    'id' => $idx + 1,
                    'nombre' => $nombre,
                    'slug' => Str::slug($nombre),
                    'emoji' => null,
                    'orden' => $idx + 1,
                    'es_bebida_bar_stars' => in_array($nombre, Producto::BEVERAGE_CATEGORIES, true),
                ];
            });
        }

        return response()->json([
            'categorias' => $categorias,
            'productos' => $productos->values(),
        ]);
    }

    public function config()
    {
        $schedule = RestaurantScheduleService::statusNow();
        $config = PedidoConfigService::getGroup();

        return response()->json([
            'abierto_ahora' => $schedule['abierto_ahora'],
            'recepcion_activa' => $schedule['recepcion_activa'],
            'disponible_para_pedir' => $schedule['disponible_para_pedir'],
            'mensaje_estado' => $schedule['mensaje_estado'],
            'horario_hoy' => $schedule['horario_hoy'],
            'horarios' => $schedule['horarios'],
            'zonas_envio' => $config['zonas_envio'] ?? [],
            'tiempos_estimados' => [
                'domicilio' => (int) ($config['tiempo_estimado_domicilio_min'] ?? 40),
                'recoger' => (int) ($config['tiempo_estimado_recoger_min'] ?? 20),
                'domicilio_min' => (int) ($config['tiempo_estimado_domicilio_min'] ?? 40),
                'recoger_min' => (int) ($config['tiempo_estimado_recoger_min'] ?? 20),
            ],
            'transferencia' => [
                'banco_nombre' => $config['banco_nombre'] ?? '',
                'banco_beneficiario' => $config['banco_beneficiario'] ?? '',
                'banco_clabe' => $config['banco_clabe'] ?? '',
                'banco_cuenta' => $config['banco_cuenta'] ?? '',
                'instrucciones' => $config['banco_instrucciones'] ?? '',
                'banco' => $config['banco_nombre'] ?? '',
                'beneficiario' => $config['banco_beneficiario'] ?? '',
                'clabe' => $config['banco_clabe'] ?? '',
                'cuenta' => $config['banco_cuenta'] ?? '',
            ],
            'whatsapp_pedidos' => $config['whatsapp_pedidos'] ?? '522828253243',
            'foodbooking' => [
                'mostrar' => filter_var($config['mostrar_enlace_foodbooking'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'url' => $config['foodbooking_url'] ?? '',
            ],
            'impresion' => [
                'comandas_auto' => filter_var($config['comandas_auto'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'ancho_ticket_mm' => (int) ($config['ancho_ticket_mm'] ?? 58),
                'impresora_modelo' => $config['impresora_modelo'] ?? 'POS-5890U',
                'auto_imprimir_confirmar' => filter_var($config['auto_imprimir_confirmar'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'ancho_mm' => (int) ($config['ancho_ticket_mm'] ?? 58),
                'modelo' => $config['impresora_modelo'] ?? 'POS-5890U',
            ],
            'points_per_peso' => (float) LoyaltyConfig::get('points_per_peso'),
        ]);
    }

    public function store(Request $request)
    {
        $schedule = RestaurantScheduleService::statusNow();
        if (! $schedule['disponible_para_pedir']) {
            return response()->json([
                'message' => $schedule['mensaje_estado'] ?: 'El restaurante no está recibiendo pedidos en este momento.',
            ], 422);
        }

        $tieneUbicacionExacta = $request->filled('ubicacion_lat') && $request->filled('ubicacion_lng');
        $requiereDireccionManual = Rule::requiredIf(
            fn () => $request->input('tipo_entrega') === 'domicilio' && ! $tieneUbicacionExacta
        );

        $validated = $request->validate([
            'tipo_entrega' => 'required|in:domicilio,recoger',
            'cliente_nombre' => 'required|string|max:120',
            'cliente_telefono' => 'required|string|max:30',
            'cliente_email' => 'nullable|email|max:150',
            'zona_id' => 'required_if:tipo_entrega,domicilio|nullable|string|max:60',
            'direccion_calle' => [$requiereDireccionManual, 'nullable', 'string', 'max:255'],
            'direccion_colonia' => [$requiereDireccionManual, 'nullable', 'string', 'max:150'],
            'direccion_referencias' => [$requiereDireccionManual, 'nullable', 'string', 'max:500'],
            'ubicacion_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:ubicacion_lng'],
            'ubicacion_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:ubicacion_lat'],
            'metodo_pago' => 'required|in:efectivo,transferencia,terminal',
            'pago_con' => 'nullable|numeric|min:0',
            'transferencia_referencia' => 'nullable|string|max:100',
            'comprobante' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'notas' => 'nullable|string|max:1000',
            'items' => 'required',
        ]);

        $itemsInput = $request->input('items');
        if (is_string($itemsInput)) {
            $itemsInput = json_decode($itemsInput, true);
        }
        if (! is_array($itemsInput) || empty($itemsInput)) {
            throw ValidationException::withMessages(['items' => ['El carrito de pedidos no puede estar vacío.']]);
        }

        $tipoEntrega = $validated['tipo_entrega'];
        $zonaId = $validated['zona_id'] ?? null;
        $metodoPago = $validated['metodo_pago'];
        $pagoCon = isset($validated['pago_con']) && $validated['pago_con'] !== '' ? (float) $validated['pago_con'] : null;

        $pricing = PedidoPricingService::calculate($itemsInput, $tipoEntrega, $zonaId, $metodoPago, $pagoCon);

        $comprobantePath = null;
        if ($metodoPago === 'transferencia' && $request->hasFile('comprobante')) {
            $comprobantePath = Storage::disk('local')->putFile('comprobantes_pedidos', $request->file('comprobante'));
        }

        $user = $request->user('sanctum') ?? $request->user();

        try {
            $result = PedidoCreator::create(
                array_merge($validated, ['pago_con' => $pagoCon]),
                $pricing,
                $user,
                $comprobantePath
            );
        } catch (Throwable $exception) {
            if ($comprobantePath) {
                Storage::disk('local')->delete($comprobantePath);
            }
            throw $exception;
        }

        PedidoNotificationService::notifyNewOrder($result['pedido']);

        return response()->json([
            'message' => 'Pedido creado exitosamente.',
            'pedido' => new PedidoResource($result['pedido']),
            'tracking_token' => $result['tracking_token'],
            'tracking_url' => $result['pedido']->trackingUrl(),
        ], 201);
    }

    public function seguimiento(Request $request, string $folio)
    {
        $pedido = Pedido::where('folio', $folio)->with(['itemsRelation', 'statusLogs', 'repartidor'])->firstOrFail();

        $token = (string) $request->query('token', '');
        $user = $request->user('sanctum') ?? $request->user();

        $authorized = false;
        if ($token !== '' && $pedido->tracking_token && hash_equals((string) $pedido->tracking_token, $token)) {
            $authorized = true;
        } elseif ($user && ($user->id === $pedido->user_id || $user->hasPermission('pedidos.ver_tablero'))) {
            $authorized = true;
        }

        if (! $authorized) {
            return response()->json(['message' => 'No autorizado para ver el seguimiento de este pedido.'], 403);
        }

        $esPropio = $user && $pedido->user_id === $user->id;
        $reclamable = $pedido->esReclamable();
        $factura = $esPropio
            ? Factura::where('pedido_id', $pedido->id)->latest('id')->first()
            : null;

        return response()->json([
            'pedido' => new PedidoResource($pedido),
            'recibo' => [
                'es_propio' => (bool) $esPropio,
                'reclamable' => $reclamable,
                'puntos_reclamables' => $reclamable ? LoyaltyConfig::pointsForAmount((float) $pedido->total) : 0,
                'reclamo_vence_at' => $reclamable
                    ? $pedido->created_at->copy()->addDays(Pedido::DIAS_PARA_RECLAMAR)->toIso8601String()
                    : null,
                'factura_estado' => $factura?->estado,
                'puede_facturar' => $esPropio
                    && $pedido->estado === 'entregado'
                    && (! $factura || $factura->estado === 'rechazada'),
            ],
        ]);
    }

    public function misPedidos(Request $request)
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (! $user) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        $paginated = Pedido::where('user_id', $user->id)
            ->with(['itemsRelation'])
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => PedidoResource::collection($paginated->items())->resolve(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }
}

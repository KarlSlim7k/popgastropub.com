<?php

namespace App\Http\Controllers;

use App\Http\Resources\PedidoResource;
use App\Models\Factura;
use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\PedidoStatusLog;
use App\Models\Producto;
use App\Services\LoyaltyConfig;
use App\Services\PedidoConfigService;
use App\Services\PedidoNotificationService;
use App\Services\PedidoPricingService;
use App\Services\RestaurantScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

        $productos = $productosQuery->get()->map(function ($p) {
            $precioEfectivo = ($p->tiene_promo && $p->precio_promo !== null && (float) $p->precio_promo > 0)
                ? (float) $p->precio_promo
                : (float) $p->precio;

            return [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'descripcion' => $p->descripcion,
                'categoria' => $p->categoria,
                'precio' => (float) $p->precio,
                'tiene_promo' => (bool) $p->tiene_promo,
                'precio_promo' => $p->precio_promo !== null ? (float) $p->precio_promo : null,
                'precio_efectivo' => $precioEfectivo,
                'imagen' => $p->imagen,
                'destacado' => (bool) $p->destacado,
                'alergenos' => $p->alergenos ?? [],
                'tiempo_preparacion_min' => $p->tiempo_preparacion_min,
                'grupos_opciones' => PedidoPricingService::normalizeOptionGroups($p->grupos_opciones ?? []),
            ];
        });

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

        $validated = $request->validate([
            'tipo_entrega' => 'required|in:domicilio,recoger',
            'cliente_nombre' => 'required|string|max:120',
            'cliente_telefono' => 'required|string|max:30',
            'cliente_email' => 'nullable|email|max:150',
            'zona_id' => 'required_if:tipo_entrega,domicilio|nullable|string|max:60',
            'direccion_calle' => 'required_if:tipo_entrega,domicilio|nullable|string|max:255',
            'direccion_colonia' => 'required_if:tipo_entrega,domicilio|nullable|string|max:150',
            'direccion_referencias' => 'required_if:tipo_entrega,domicilio|nullable|string|max:500',
            'metodo_pago' => 'required|in:efectivo,transferencia,terminal',
            'pago_con' => 'nullable|numeric|min:0',
            'transferencia_referencia' => 'nullable|string|max:100',
            'comprobante' => 'required_if:metodo_pago,transferencia|nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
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
            $result = DB::transaction(function () use ($validated, $tipoEntrega, $zonaId, $metodoPago, $pagoCon, $comprobantePath, $user, $pricing) {
                $folio = 'POP-' . strtoupper(Str::random(6));
                while (Pedido::where('folio', $folio)->exists()) {
                    $folio = 'POP-' . strtoupper(Str::random(6));
                }

                $trackingToken = Str::random(64);
                $config = PedidoConfigService::getGroup();
                $tiempoEstimado = $tipoEntrega === 'domicilio'
                    ? (int) ($config['tiempo_estimado_domicilio_min'] ?? 40)
                    : (int) ($config['tiempo_estimado_recoger_min'] ?? 20);

                $pedido = Pedido::create([
                    'user_id' => $user?->id,
                    'folio' => $folio,
                    'tracking_token' => $trackingToken,
                    'tipo_entrega' => $tipoEntrega,
                    'cliente_nombre' => $validated['cliente_nombre'],
                    'cliente_telefono' => $validated['cliente_telefono'],
                    'cliente_email' => $validated['cliente_email'] ?? $user?->email,
                    'zona_id' => $zonaId,
                    'zona_nombre' => $pricing['zona_nombre'],
                    'direccion_calle' => $validated['direccion_calle'] ?? null,
                    'direccion_colonia' => $validated['direccion_colonia'] ?? null,
                    'direccion_referencias' => $validated['direccion_referencias'] ?? null,
                    'subtotal' => $pricing['subtotal'],
                    'costo_envio' => $pricing['costo_envio'],
                    'descuento' => $pricing['descuento'],
                    'total' => $pricing['total'],
                    'metodo_pago' => $metodoPago,
                    'estado_pago' => $metodoPago === 'transferencia' ? 'por_validar' : 'pendiente',
                    'pago_con' => $pagoCon,
                    'cambio' => $pricing['cambio'],
                    'comprobante_path' => $comprobantePath,
                    'transferencia_referencia' => $validated['transferencia_referencia'] ?? null,
                    'tiempo_estimado_min' => $tiempoEstimado,
                    'estado' => 'pendiente',
                    'notas' => $validated['notas'] ?? null,
                    'items' => $pricing['processed_items'],
                ]);

                foreach ($pricing['processed_items'] as $itemData) {
                    PedidoItem::create([
                        'pedido_id' => $pedido->id,
                        'producto_id' => $itemData['producto_id'],
                        'nombre_snapshot' => $itemData['nombre_snapshot'],
                        'categoria_snapshot' => $itemData['categoria_snapshot'],
                        'cantidad' => $itemData['cantidad'],
                        'precio_base' => $itemData['precio_base'],
                        'precio_opciones' => $itemData['precio_opciones'],
                        'precio_unitario' => $itemData['precio_unitario'],
                        'subtotal' => $itemData['subtotal'],
                        'opciones_seleccionadas' => $itemData['opciones_seleccionadas'],
                        'notas_item' => $itemData['notas_item'],
                    ]);
                }

                PedidoStatusLog::create([
                    'pedido_id' => $pedido->id,
                    'changed_by' => $user?->id,
                    'from_status' => null,
                    'to_status' => 'pendiente',
                    'comentario' => 'Pedido en línea creado por el cliente.',
                ]);

                return [
                    'pedido' => $pedido->load(['itemsRelation', 'statusLogs']),
                    'tracking_token' => $trackingToken,
                ];
            });
        } catch (Throwable $exception) {
            if ($comprobantePath) {
                Storage::disk('local')->delete($comprobantePath);
            }
            throw $exception;
        }

        PedidoNotificationService::notifyNewOrder($result['pedido']);

        $frontendBase = rtrim((string) config('app.frontend_url', 'https://popgastropub.com'), '/');
        $trackingUrl = $frontendBase . '/pedido/' . $result['pedido']->folio . '?t=' . $result['tracking_token'];

        return response()->json([
            'message' => 'Pedido creado exitosamente.',
            'pedido' => new PedidoResource($result['pedido']),
            'tracking_token' => $result['tracking_token'],
            'tracking_url' => $trackingUrl,
        ], 201);
    }

    public function seguimiento(Request $request, string $folio)
    {
        $pedido = Pedido::where('folio', $folio)->with(['itemsRelation', 'statusLogs'])->firstOrFail();

        $token = (string) $request->query('token', '');
        $user = $request->user('sanctum') ?? $request->user();

        $authorized = false;
        if ($token !== '' && $pedido->tracking_token && hash_equals((string) $pedido->tracking_token, $token)) {
            $authorized = true;
        } elseif ($user && ($user->id === $pedido->user_id || in_array($user->role, ['admin', 'mesero'], true))) {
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

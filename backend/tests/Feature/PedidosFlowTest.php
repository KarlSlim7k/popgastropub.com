<?php

namespace Tests\Feature;

use App\Models\LoyaltyTier;
use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PedidosFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setGroup('pedidos', [
            'recepcion_activa' => 'true',
            'tiempo_estimado_domicilio_min' => '40',
            'tiempo_estimado_recoger_min' => '20',
            'zonas_envio' => [
                [
                    'id' => 'zona-perote-centro',
                    'nombre' => 'Perote Centro y Fortaleza de San Carlos',
                    'descripcion' => 'Centro de Perote',
                    'badge_tone' => 'orange',
                    'minimo_pedido' => 0,
                    'costo_envio' => 0,
                    'activa' => true,
                ],
                [
                    'id' => 'zona-el-sabinal',
                    'nombre' => 'Col. El Sabinal / Sur de Perote',
                    'descripcion' => 'El Sabinal',
                    'badge_tone' => 'gold',
                    'minimo_pedido' => 150,
                    'costo_envio' => 0,
                    'activa' => true,
                ],
                [
                    'id' => 'zona-los-molinos-sierra',
                    'nombre' => 'Los Molinos / Sierra de Agua',
                    'descripcion' => 'Los Molinos y Sierra de Agua',
                    'badge_tone' => 'lightGold',
                    'minimo_pedido' => 250,
                    'costo_envio' => 0,
                    'activa' => true,
                ],
            ],
        ]);
    }

    public function test_guest_domicilio_cash_malicious_price_ignored(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        MenuCategoria::firstOrCreate(
            ['slug' => 'sushi-clasico'],
            [
                'nombre' => 'Sushi clásico',
                'activa' => true,
                'visible_en_linea' => true,
                'orden' => 1,
            ]
        );

        $producto = Producto::create([
            'nombre' => 'Roll California',
            'categoria' => 'Sushi clásico',
            'precio' => 100.00,
            'disponible' => true,
            'orden_en_linea' => true,
            'orden_categoria' => 1,
        ]);

        $response = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Juan Pérez',
            'cliente_telefono' => '2821234567',
            'cliente_email' => 'juan@test.com',
            'zona_id' => 'zona-perote-centro',
            'direccion_calle' => 'Justo Sierra 11',
            'direccion_colonia' => 'Centro',
            'direccion_referencias' => 'Portón negro frente al parque',
            'metodo_pago' => 'efectivo',
            'pago_con' => 500.00,
            'items' => [
                [
                    'producto_id' => $producto->id,
                    'cantidad' => 2,
                    'precio' => 1.00, // intento de manipulación en cliente
                ],
            ],
        ]);

        $response->assertCreated();
        $folio = $response->json('pedido.folio');
        $this->assertNotEmpty($folio);
        $this->assertNotEmpty($response->json('tracking_token'));

        $pedido = Pedido::where('folio', $folio)->firstOrFail();
        $this->assertSame(200.00, (float) $pedido->subtotal);
        $this->assertSame(0.00, (float) $pedido->costo_envio);
        $this->assertSame(200.00, (float) $pedido->total);
        $this->assertSame(300.00, (float) $pedido->cambio);

        Carbon::setTestNow();
    }

    public function test_perote_shipping_zones_minimums(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        $producto = Producto::create([
            'nombre' => 'Snack Bar',
            'categoria' => 'Snacks',
            'precio' => 75.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $base = [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Test Zona',
            'cliente_telefono' => '2821111111',
            'direccion_calle' => 'Calle 1',
            'direccion_colonia' => 'Perote',
            'direccion_referencias' => 'Casa blanca',
            'metodo_pago' => 'efectivo',
        ];

        // 1. Perote Centro ($0 min): $75 pasa (201)
        $this->postJson('/api/pedidos', $base + [
            'zona_id' => 'zona-perote-centro',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();

        // 2. El Sabinal ($150 min): $75 falla (422), $150 pasa (201)
        $this->postJson('/api/pedidos', $base + [
            'zona_id' => 'zona-el-sabinal',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertStatus(422);

        $this->postJson('/api/pedidos', $base + [
            'zona_id' => 'zona-el-sabinal',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 2]],
        ])->assertCreated();

        // 3. Los Molinos / Sierra ($250 min): $225 falla (422), $300 pasa (201)
        $this->postJson('/api/pedidos', $base + [
            'zona_id' => 'zona-los-molinos-sierra',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 3]],
        ])->assertStatus(422);

        $this->postJson('/api/pedidos', $base + [
            'zona_id' => 'zona-los-molinos-sierra',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 4]],
        ])->assertCreated();

        Carbon::setTestNow();
    }

    public function test_domicilio_exact_geolocation_without_manual_address(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        $producto = Producto::create([
            'nombre' => 'Roll Ubicación',
            'categoria' => 'Sushi clásico',
            'precio' => 110.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        // Falla 422 si no hay ni dirección manual ni coordenadas
        $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Cliente GPS',
            'cliente_telefono' => '2821234567',
            'zona_id' => 'zona-perote-centro',
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertStatus(422);

        // Pasa 201 con ubicación exacta sin campos manuales
        $response = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Cliente GPS',
            'cliente_telefono' => '2821234567',
            'zona_id' => 'zona-perote-centro',
            'ubicacion_lat' => 19.562412,
            'ubicacion_lng' => -97.241234,
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);

        $response->assertCreated()
            ->assertJsonPath('pedido.ubicacion_maps_url', 'https://www.google.com/maps?q=19.562412,-97.241234');

        Carbon::setTestNow();
    }

    public function test_option_groups_validation_and_pricing(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        $producto = Producto::create([
            'nombre' => 'Alitas BBQ',
            'categoria' => 'ALITAS',
            'precio' => 120.00,
            'disponible' => true,
            'orden_en_linea' => true,
            'grupos_opciones' => [
                [
                    'id' => 'salsa',
                    'nombre' => 'Salsa',
                    'requerido' => true,
                    'multiple' => false,
                    'min_selecciones' => 1,
                    'max_selecciones' => 1,
                    'opciones' => [
                        ['id' => 'bbq', 'nombre' => 'BBQ', 'precio_extra' => 0, 'disponible' => true],
                        ['id' => 'mango', 'nombre' => 'Mango Habanero', 'precio_extra' => 15, 'disponible' => true],
                    ],
                ],
            ],
        ]);

        // Falla 422 si omite grupo requerido
        $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test Opciones',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'items' => [
                ['producto_id' => $producto->id, 'cantidad' => 1, 'opciones' => []],
            ],
        ])->assertStatus(422);

        // Pasa y suma precio_extra
        $response = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test Opciones',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'items' => [
                [
                    'producto_id' => $producto->id,
                    'cantidad' => 2,
                    'opciones' => [['grupo_id' => 'salsa', 'opcion_id' => 'mango']],
                ],
            ],
        ]);
        $response->assertCreated();

        $pedido = Pedido::where('folio', $response->json('pedido.folio'))->with('itemsRelation')->firstOrFail();
        $this->assertSame(270.00, (float) $pedido->total); // (120 + 15) * 2
        $this->assertSame(135.00, (float) $pedido->itemsRelation->first()->precio_unitario);

        Carbon::setTestNow();
    }

    public function test_transferencia_spei_and_security_restrictions(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
        Storage::fake('local');

        $producto = Producto::create([
            'nombre' => 'Limonada Mineral',
            'categoria' => 'BEBIDAS.',
            'precio' => 50.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        // Transferencia sin comprobante es válida (personal contacta al cliente)
        $sinComprobante = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test SPEI Directo',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'transferencia',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);
        $sinComprobante->assertCreated();
        $this->assertSame('por_validar', $sinComprobante->json('pedido.estado_pago'));
        $this->assertFalse($sinComprobante->json('pedido.tiene_comprobante'));

        // Éxito con comprobante guardado en disco privado 'local'
        $response = $this->post('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test SPEI',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'transferencia',
            'transferencia_referencia' => 'REF12345',
            'comprobante' => UploadedFile::fake()->image('spei.jpg'),
            'items' => json_encode([['producto_id' => $producto->id, 'cantidad' => 1]]),
        ], ['Accept' => 'application/json']);
        $response->assertCreated();

        $folio = $response->json('pedido.folio');
        $token = $response->json('tracking_token');

        $pedido = Pedido::where('folio', $folio)->firstOrFail();
        $this->assertSame('por_validar', $pedido->estado_pago);
        $this->assertNotNull($pedido->comprobante_path);
        Storage::disk('local')->assertExists($pedido->comprobante_path);

        // Sin token o token incorrecto -> 403
        $this->getJson("/api/pedidos/seguimiento/{$folio}")->assertStatus(403);
        $this->getJson("/api/pedidos/seguimiento/{$folio}?token=wrongtoken")->assertStatus(403);

        // Token válido -> 200
        $this->getJson("/api/pedidos/seguimiento/{$folio}?token={$token}")
            ->assertOk()
            ->assertJsonPath('pedido.folio', $folio);

        // Cliente ajeno no puede descargar comprobante -> 403
        $cliente = User::create([
            'name' => 'Cliente Ajeno',
            'email' => 'ajeno@test.com',
            'password' => bcrypt('password'),
            'role' => 'cliente',
        ]);
        $this->actingAs($cliente, 'sanctum')
            ->getJson("/api/staff/pedidos/{$pedido->id}/comprobante")
            ->assertStatus(403);

        Carbon::setTestNow();
    }

    public function test_authenticated_user_sanctum_and_loyalty_points_crediting(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        LoyaltyTier::create([
            'name' => 'POP Lover',
            'slug' => 'lover',
            'min_points' => 500,
            'max_points' => 1499,
            'config' => json_encode(['points_multiplier' => 1.1]),
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $user = User::create([
            'name' => 'Cliente VIP',
            'email' => 'vip@test.com',
            'password' => bcrypt('password'),
            'role' => 'cliente',
            'points' => 600,
        ]);

        $admin = User::create([
            'name' => 'Admin POP',
            'email' => 'admin-pts@test.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $producto = Producto::create([
            'nombre' => 'Charola POP',
            'categoria' => 'CHAROLAS',
            'precio' => 1000.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => $user->name,
            'cliente_telefono' => '2821234567',
            'cliente_email' => $user->email,
            'metodo_pago' => 'terminal',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);
        $response->assertCreated();

        $pedido = Pedido::where('folio', $response->json('pedido.folio'))->firstOrFail();
        $this->assertSame($user->id, $pedido->user_id);

        // Avanzar hasta 'listo' no acredita puntos
        foreach (['confirmado', 'en_preparacion', 'listo'] as $estado) {
            $this->actingAs($admin, 'sanctum')->patchJson("/api/staff/pedidos/{$pedido->id}/status", [
                'estado' => $estado,
            ])->assertOk();

            $this->assertSame(600, $user->fresh()->points);
            $this->assertNull($pedido->fresh()->puntos_acreditados_at);
        }

        // Al marcar 'entregado': 100 base * 1.1 (Lover) = 110 puntos -> 710 total
        $this->actingAs($admin, 'sanctum')->patchJson("/api/staff/pedidos/{$pedido->id}/status", [
            'estado' => 'entregado',
        ])->assertOk();

        $pedido->refresh();
        $user->refresh();

        $this->assertNotNull($pedido->puntos_acreditados_at);
        $this->assertSame(110, (int) $pedido->puntos_ganados);
        $this->assertSame(710, (int) $user->points);
        $this->assertSame(1, (int) $user->orders_count);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $user->id,
            'points' => 110,
        ]);

        // Segundo intento no duplica puntos
        $this->actingAs($admin, 'sanctum')->patchJson("/api/staff/pedidos/{$pedido->id}/status", [
            'estado' => 'entregado',
        ])->assertOk();
        $this->assertSame(710, (int) $user->fresh()->points);

        Carbon::setTestNow();
    }

    public function test_schedules_and_operational_pause(): void
    {
        $producto = Producto::create([
            'nombre' => 'Yakimeshi',
            'categoria' => 'Japón en tu mesa',
            'precio' => 75.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $payload = [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test Horario',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ];

        // Martes cerrado (2026-12-08 16:00:00) -> 422
        Carbon::setTestNow(Carbon::parse('2026-12-08 16:00:00', 'America/Mexico_City'));
        $this->postJson('/api/pedidos', $payload)->assertStatus(422);

        // Lunes antes de apertura (12:00) -> 422
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'America/Mexico_City'));
        $this->postJson('/api/pedidos', $payload)->assertStatus(422);

        // Lunes después de cierre (21:45) -> 422
        Carbon::setTestNow(Carbon::parse('2026-12-07 21:45:00', 'America/Mexico_City'));
        $this->postJson('/api/pedidos', $payload)->assertStatus(422);

        // Lunes dentro de horario (16:00) -> 201
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
        $this->postJson('/api/pedidos', $payload)->assertCreated();

        // Pausa operativa manual -> 422
        Setting::setGroup('pedidos', ['recepcion_activa' => 'false']);
        $this->postJson('/api/pedidos', $payload)->assertStatus(422);

        Carbon::setTestNow();
    }

    public function test_exclusion_of_games_and_offline_products(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        $juegos = Producto::create([
            'nombre' => 'Billar 1 hora',
            'categoria' => 'JUEGOS',
            'precio' => 50.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $offline = Producto::create([
            'nombre' => 'Refill Coca-Cola',
            'categoria' => 'BEBIDAS.',
            'precio' => 45.00,
            'disponible' => true,
            'orden_en_linea' => false,
        ]);

        $base = [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Test',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
        ];

        $this->postJson('/api/pedidos', $base + ['items' => [['producto_id' => $juegos->id, 'cantidad' => 1]]])
            ->assertStatus(422);

        $this->postJson('/api/pedidos', $base + ['items' => [['producto_id' => $offline->id, 'cantidad' => 1]]])
            ->assertStatus(422);

        Carbon::setTestNow();
    }

    public function test_modular_nocode_crud_and_bar_stars_separation(): void
    {
        $admin = User::create([
            'name' => 'Admin Menú',
            'email' => 'admin-menu@test.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        // Crear categoría de comida en /api/admin/menu-categorias
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/menu-categorias', [
            'nombre' => 'Comida Especial',
            'emoji' => '🍱',
            'visible_en_linea' => true,
            'es_bebida_bar_stars' => false,
            'orden' => 5,
        ])->assertCreated();

        // Crear platillo con optionGroups en /api/admin/menu
        $menuResponse = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/menu', [
            'name' => 'Platillo Comida',
            'category' => 'Comida Especial',
            'price' => 180.00,
            'active' => true,
            'onlineOrderable' => true,
            'ranking_points' => 99, // debe forzarse a 0 porque no es Bar Stars
            'optionGroups' => [
                [
                    'group_name' => 'Guarnición',
                    'required' => false,
                    'multiple' => false,
                    'options' => [['name' => 'Papas', 'price_extra' => 0]],
                ],
            ],
        ]);
        $menuResponse->assertCreated();
        $this->assertSame(0, (int) $menuResponse->json('ranking_points'));

        // Aparece en /api/pedidos/catalogo
        $this->getJson('/api/pedidos/catalogo')
            ->assertOk()
            ->assertJsonFragment(['nombre' => 'Platillo Comida']);

        // NO aparece en /api/menu (exclusivo de bebidas)
        $this->getJson('/api/menu')
            ->assertOk()
            ->assertJsonMissing(['nombre' => 'Platillo Comida']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\Mesero;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CapturaPersonalTest extends TestCase
{
    use RefreshDatabase;

    private Producto $roll;

    private Producto $soloLocal;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->enHorario();

        Setting::setGroup('pedidos', [
            'captura_personal' => 'true',
            'recepcion_activa' => 'true',
            'zonas_envio' => json_encode([[
                'id' => 'centro', 'nombre' => 'Centro', 'minimo_pedido' => 0, 'costo_envio' => 30, 'activa' => true,
            ]]),
        ]);

        $this->roll = Producto::create([
            'nombre' => 'Roll', 'categoria' => 'Sushi', 'precio' => 100,
            'tiene_promo' => true, 'precio_promo' => 90,
            'disponible' => true, 'orden_en_linea' => true,
            'grupos_opciones' => [[
                'id' => 'salsa', 'nombre' => 'Salsa',
                'opciones' => [['id' => 'anguila', 'nombre' => 'Anguila', 'precio_extra' => 15]],
            ]],
        ]);
        $this->soloLocal = Producto::create([
            'nombre' => 'Cerveza de barril', 'categoria' => 'Bebidas', 'precio' => 55,
            'disponible' => true, 'orden_en_linea' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enHorario(): void
    {
        // Lunes 16:00 en Perote.
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Captura',
            'email' => $role.Str::random(6).'@captura.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function mesero(): Mesero
    {
        return Mesero::create(['user_id' => $this->user('mesero')->id, 'nombre' => 'Otro mesero', 'activo' => true]);
    }

    private function carrito(): array
    {
        return [[
            'producto_id' => $this->roll->id,
            'cantidad' => 2,
            'opciones' => [['grupo_id' => 'salsa', 'opcion_id' => 'anguila']],
        ]];
    }

    private function mesa(array $extra = []): array
    {
        return $extra + [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => $this->carrito(),
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    private function capturar(User $user, array $body)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/staff/pedidos', $body);
    }

    public function test_mesa_nace_confirmada_sin_envio_ni_enlace_de_seguimiento(): void
    {
        $oficina = $this->user('oficina');
        $mesero = $this->mesero();

        $response = $this->capturar($oficina, $this->mesa(['mesero_id' => $mesero->id]))
            ->assertCreated()
            ->assertJsonPath('tracking_url', null)
            ->assertJsonPath('pedido.estado', 'confirmado')
            ->assertJsonPath('pedido.canal_origen', 'mesa')
            ->assertJsonPath('pedido.mesa.nombre', 'Mesa 1')
            ->assertJsonPath('pedido.mesero.id', $mesero->id)
            ->assertJsonPath('pedido.cliente_nombre', 'Mesa 1')
            ->assertJsonPath('pedido.reclamo', null);

        $pedido = Pedido::findOrFail($response->json('pedido.id'));
        $this->assertNotNull($pedido->confirmado_at);
        $this->assertNull($pedido->user_id);
        $this->assertSame($oficina->id, $pedido->capturado_por_user_id);
        $this->assertSame(0.0, (float) $pedido->costo_envio);
        $this->assertSame(210.0, (float) $pedido->total);
        $this->assertFalse($pedido->esReclamable());
        $this->assertDatabaseHas('pedido_status_logs', [
            'pedido_id' => $pedido->id, 'to_status' => 'confirmado', 'changed_by' => $oficina->id,
        ]);

        $this->getJson('/api/staff/pedidos?bucket=en_cocina')
            ->assertOk()
            ->assertJsonPath('data.0.id', $pedido->id);
    }

    public function test_mismo_carrito_cuesta_igual_en_web_y_en_captura(): void
    {
        $web = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Web', 'cliente_telefono' => '2820000000',
            'zona_id' => 'centro', 'direccion_calle' => 'Calle 1',
            'direccion_colonia' => 'Centro', 'direccion_referencias' => 'Azul',
            'metodo_pago' => 'efectivo',
            'items' => $this->carrito(),
        ])->assertCreated();

        $interno = $this->capturar($this->user('oficina'), [
            'canal_origen' => 'llamada', 'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Llamada', 'cliente_telefono' => '2820000000',
            'zona_id' => 'centro', 'direccion_calle' => 'Calle 1', 'direccion_colonia' => 'Centro',
            'items' => $this->carrito(),
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        foreach (['subtotal', 'costo_envio', 'total'] as $campo) {
            $this->assertEquals($web->json("pedido.$campo"), $interno->json("pedido.$campo"), $campo);
        }
        $this->assertSame('web', $web->json('pedido.canal_origen'));
        $this->assertStringContainsString('/pedido/'.$interno->json('pedido.folio').'?t=', $interno->json('tracking_url'));
    }

    public function test_producto_fuera_de_linea_se_acepta_en_interno_y_no_en_web(): void
    {
        $items = [['producto_id' => $this->soloLocal->id, 'cantidad' => 1]];

        $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger', 'cliente_nombre' => 'Web', 'cliente_telefono' => '2820000000',
            'metodo_pago' => 'efectivo', 'items' => $items,
        ])->assertStatus(422);

        $this->capturar($this->user('oficina'), $this->mesa(['items' => $items]))->assertCreated();

        $ids = $this->getJson('/api/staff/catalogo-interno')->assertOk()->json('productos.*.id');
        $this->assertContains($this->soloLocal->id, $ids);
    }

    public function test_juegos_y_agotados_siguen_bloqueados(): void
    {
        $juego = Producto::create(['nombre' => 'Billar', 'categoria' => 'JUEGOS', 'precio' => 50, 'disponible' => true]);
        $oficina = $this->user('oficina');

        $this->capturar($oficina, $this->mesa(['items' => [['producto_id' => $juego->id, 'cantidad' => 1]]]))
            ->assertStatus(422);
        $this->soloLocal->update(['disponible' => false]);
        $this->capturar($oficina, $this->mesa(['items' => [['producto_id' => $this->soloLocal->id, 'cantidad' => 1]]]))
            ->assertStatus(422);
        $this->assertSame(0, Pedido::count());
    }

    public static function cerradoProvider(): array
    {
        return [
            'martes' => ['2026-12-08 16:00:00'],
            'antes de abrir' => ['2026-12-07 11:00:00'],
            'despuÃ©s de cerrar' => ['2026-12-07 23:00:00'],
        ];
    }

    #[DataProvider('cerradoProvider')]
    public function test_fuera_de_horario_no_se_captura(string $momento): void
    {
        $body = $this->mesa();
        Carbon::setTestNow(Carbon::parse($momento, 'America/Mexico_City'));

        $this->capturar($this->user('oficina'), $body)->assertStatus(422);
        $this->assertSame(0, Pedido::count());
    }

    public function test_pausa_web_no_bloquea_la_captura(): void
    {
        Setting::setGroup('pedidos', ['recepcion_activa' => 'false']);

        $this->capturar($this->user('mesero'), $this->mesa())->assertCreated();
    }

    public function test_con_la_bandera_apagada_no_se_captura(): void
    {
        Setting::setGroup('pedidos', ['captura_personal' => 'false']);
        $oficina = $this->user('oficina');

        $this->capturar($oficina, $this->mesa())->assertStatus(422);
        $this->getJson('/api/staff/catalogo-interno')->assertStatus(422);
        $this->assertSame(0, Pedido::count());
    }

    public function test_misma_idempotency_key_crea_un_solo_pedido(): void
    {
        $body = $this->mesa();
        $oficina = $this->user('oficina');

        $primero = $this->capturar($oficina, $body)->assertCreated()->json('pedido.id');

        // El reintento devuelve el mismo pedido aunque el local ya haya cerrado.
        Carbon::setTestNow(Carbon::parse('2026-12-07 23:00:00', 'America/Mexico_City'));
        $this->capturar($oficina, $body)->assertOk()->assertJsonPath('pedido.id', $primero);

        $this->assertSame(1, Pedido::count());
        $this->assertSame(1, PedidoItem::count());
    }

    public function test_carrera_con_la_misma_clave_devuelve_el_existente(): void
    {
        $body = $this->mesa();
        // Otra peticiÃ³n guarda la misma clave despuÃ©s de nuestra bÃºsqueda y antes
        // del INSERT: el pricing (que lee productos) cae justo en ese hueco.
        Producto::retrieved(function () use ($body) {
            if (! Pedido::where('idempotency_key', $body['idempotency_key'])->exists()) {
                Pedido::create([
                    'folio' => 'POP-CARRERA', 'idempotency_key' => $body['idempotency_key'], 'estado' => 'confirmado', 'total' => 0,
                ]);
            }
        });

        $this->capturar($this->user('oficina'), $body)
            ->assertOk()
            ->assertJsonPath('pedido.folio', 'POP-CARRERA');
        $this->assertSame(1, Pedido::count());
    }

    public function test_validaciones_de_captura(): void
    {
        $oficina = $this->user('oficina');

        $sinMesa = $this->mesa();
        unset($sinMesa['mesa_id']);
        $this->capturar($oficina, $sinMesa)->assertStatus(422)->assertJsonValidationErrors('mesa_id');

        Mesa::where('numero', 2)->update(['activa' => false]);
        $this->capturar($oficina, $this->mesa(['mesa_id' => Mesa::where('numero', 2)->value('id')]))
            ->assertJsonValidationErrors('mesa_id');

        $this->capturar($oficina, [
            'canal_origen' => 'telegrama', 'tipo_entrega' => 'domicilio',
            'items' => $this->carrito(), 'idempotency_key' => 'no-es-uuid',
        ])->assertJsonValidationErrors([
            'canal_origen', 'cliente_nombre', 'cliente_telefono', 'zona_id',
            'direccion_calle', 'direccion_colonia', 'idempotency_key',
        ]);
    }

    public function test_mesa_no_puede_ir_en_camino(): void
    {
        $oficina = $this->user('oficina');
        $id = $this->capturar($oficina, $this->mesa())->json('pedido.id');

        foreach (['en_preparacion', 'listo'] as $estado) {
            $this->patchJson("/api/staff/pedidos/$id/status", ['estado' => $estado])->assertOk();
        }
        $this->patchJson("/api/staff/pedidos/$id/status", ['estado' => 'en_camino'])
            ->assertStatus(422)->assertJsonValidationErrors('estado');
        $this->patchJson("/api/staff/pedidos/$id/status", ['estado' => 'entregado'])->assertOk();
    }

    public static function sinPermisoProvider(): array
    {
        return [['cocina'], ['barra'], ['cliente']];
    }

    #[DataProvider('sinPermisoProvider')]
    public function test_roles_sin_permiso_reciben_403(string $role): void
    {
        $id = $this->capturar($this->user('oficina'), $this->mesa())->json('pedido.id');

        $this->actingAs($this->user($role), 'sanctum');
        $this->getJson('/api/staff/catalogo-interno')->assertForbidden();
        $this->postJson('/api/staff/pedidos', $this->mesa())->assertForbidden();
        $this->postJson("/api/staff/pedidos/$id/items", ['items' => $this->carrito()])->assertForbidden();
        $this->assertSame(1, Pedido::count());
    }

    public function test_body_malicioso_se_ignora_y_el_mesero_queda_como_responsable(): void
    {
        $user = $this->user('mesero');
        $otro = $this->mesero();
        $admin = $this->user('admin');

        $id = $this->capturar($user, $this->mesa([
            'role' => 'admin',
            'user_id' => $admin->id,
            'capturado_por' => $admin->id,
            'capturado_por_user_id' => $admin->id,
            'mesero_id' => $otro->id,
            'estado' => 'entregado',
            'estado_pago' => 'pagado',
            'total' => 1,
            'items' => [['producto_id' => $this->roll->id, 'cantidad' => 1, 'precio' => 1, 'precio_unitario' => 1]],
        ]))->assertCreated()->json('pedido.id');

        $pedido = Pedido::findOrFail($id);
        $this->assertNull($pedido->user_id);
        $this->assertSame($user->id, $pedido->capturado_por_user_id);
        $this->assertSame(Mesero::where('user_id', $user->id)->value('id'), $pedido->mesero_id);
        $this->assertSame('confirmado', $pedido->estado);
        $this->assertSame('pendiente', $pedido->estado_pago);
        $this->assertSame(90.0, (float) $pedido->total);
        $this->assertSame('mesero', $user->fresh()->role);
    }

    public function test_agregar_items_recalcula_el_total(): void
    {
        $oficina = $this->user('oficina');
        $id = $this->capturar($oficina, $this->mesa())->json('pedido.id');
        // El precio de la primera ronda no cambia aunque cambie el del menÃº.
        $this->roll->update(['precio_promo' => 500]);

        $this->postJson("/api/staff/pedidos/$id/items", [
            'items' => [['producto_id' => $this->soloLocal->id, 'cantidad' => 2, 'precio' => 1]],
        ])
            ->assertOk()
            ->assertJsonPath('pedido.subtotal', 320)
            ->assertJsonPath('pedido.total', 320)
            ->assertJsonCount(2, 'pedido.items');

        $this->assertCount(2, Pedido::findOrFail($id)->items);
        $this->assertDatabaseHas('pedido_status_logs', [
            'pedido_id' => $id, 'comentario' => 'Productos agregados por '.$oficina->name,
        ]);
    }

    public function test_no_se_agregan_items_a_pedidos_cerrados_o_cobrados(): void
    {
        $this->actingAs($this->user('oficina'), 'sanctum');
        foreach ([['estado' => 'entregado'], ['estado' => 'cancelado'], ['estado_pago' => 'pagado']] as $cambio) {
            $id = $this->postJson('/api/staff/pedidos', $this->mesa())->json('pedido.id');
            Pedido::findOrFail($id)->update($cambio);

            $this->postJson("/api/staff/pedidos/$id/items", ['items' => $this->carrito()])->assertStatus(422);
            $this->assertSame(1, PedidoItem::where('pedido_id', $id)->count());
        }
    }

    public function test_mesero_solo_agrega_a_pedidos_propios_o_asignados(): void
    {
        $dueno = $this->user('mesero');
        $ajeno = $this->user('mesero');
        $oficina = $this->user('oficina');
        $items = ['items' => $this->carrito()];

        $propio = $this->capturar($dueno, $this->mesa())->json('pedido.id');
        $this->actingAs($ajeno, 'sanctum')->postJson("/api/staff/pedidos/$propio/items", $items)->assertForbidden();
        $this->actingAs($dueno, 'sanctum')->postJson("/api/staff/pedidos/$propio/items", $items)->assertOk();

        $asignado = $this->capturar($oficina, $this->mesa([
            'mesero_id' => Mesero::where('user_id', $dueno->id)->value('id'),
        ]))->json('pedido.id');
        $this->actingAs($ajeno, 'sanctum')->postJson("/api/staff/pedidos/$asignado/items", $items)->assertForbidden();
        $this->actingAs($dueno, 'sanctum')->postJson("/api/staff/pedidos/$asignado/items", $items)->assertOk();
    }

    public function test_mesero_solo_ve_y_entrega_sus_pedidos(): void
    {
        $this->enHorario();
        $dueno = $this->user('mesero');
        $ajeno = $this->user('mesero');
        $id = $this->capturar($dueno, $this->mesa())->json('pedido.id');

        $this->actingAs($ajeno, 'sanctum')->getJson("/api/staff/captura/pedidos/$id/estado")->assertForbidden();
        $this->actingAs($ajeno, 'sanctum')->patchJson("/api/staff/captura/pedidos/$id/entregado")->assertForbidden();

        $this->actingAs($dueno, 'sanctum')->getJson("/api/staff/captura/pedidos/$id/estado")
            ->assertOk()->assertJsonPath('pedido.estado', 'confirmado');

        Pedido::whereKey($id)->update(['estado' => 'listo']);
        $this->actingAs($dueno, 'sanctum')->patchJson("/api/staff/captura/pedidos/$id/entregado")
            ->assertOk()->assertJsonPath('pedido.estado', 'entregado');
    }
}

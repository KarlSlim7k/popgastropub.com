<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\MenuCategoria;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use App\Services\PedidoItemsService;
use App\Services\PedidoVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KdsTest extends TestCase
{
    use RefreshDatabase;

    private Producto $roll;

    private Producto $cerveza;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
        Setting::setGroup('pedidos', ['captura_personal' => 'true', 'recepcion_activa' => 'true']);

        MenuCategoria::updateOrCreate(['slug' => 'sushi'], ['nombre' => 'Sushi', 'orden' => 1, 'activa' => true, 'estacion' => 'cocina']);
        MenuCategoria::updateOrCreate(['slug' => 'bebidas'], ['nombre' => 'Bebidas', 'orden' => 2, 'activa' => true, 'estacion' => 'barra', 'es_bebida_bar_stars' => true]);

        $this->roll = Producto::create(['nombre' => 'Roll', 'categoria' => 'Sushi', 'precio' => 100, 'disponible' => true, 'orden_en_linea' => true]);
        $this->cerveza = Producto::create(['nombre' => 'Cerveza', 'categoria' => 'Bebidas', 'precio' => 55, 'disponible' => true, 'orden_en_linea' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'Nombre Apellido '.ucfirst($role),
            'email' => $role.Str::random(6).'@kds.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    /** Pedido de mesa con un roll (cocina) y una cerveza (barra), capturado por oficina. */
    private function pedidoMesa(): Pedido
    {
        $resp = $this->actingAs($this->user('oficina'), 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [
                ['producto_id' => $this->roll->id, 'cantidad' => 2, 'notas' => 'Sin ajonjolí'],
                ['producto_id' => $this->cerveza->id, 'cantidad' => 1],
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        return Pedido::findOrFail($resp->json('pedido.id'));
    }

    private function item(Pedido $p, string $estacion): PedidoItem
    {
        return $p->itemsRelation()->where('estacion', $estacion)->firstOrFail();
    }

    private function mover(User $u, PedidoItem $i, string $estado)
    {
        return $this->actingAs($u, 'sanctum')->patchJson("/api/kds/items/{$i->id}", ['estado' => $estado]);
    }

    public function test_los_items_guardan_su_estacion_al_crearse(): void
    {
        $p = $this->pedidoMesa();

        $this->assertSame('cocina', $this->item($p, 'cocina')->nombre_snapshot === 'Roll' ? 'cocina' : 'x');
        $this->assertSame('Cerveza', $this->item($p, 'barra')->nombre_snapshot);
        $this->assertSame('pendiente', $this->item($p, 'barra')->estado);
    }

    public function test_cocina_solo_ve_y_mueve_lo_suyo(): void
    {
        $p = $this->pedidoMesa();
        $cocina = $this->user('cocina');

        $json = $this->actingAs($cocina, 'sanctum')->getJson('/api/kds/cocina')->assertOk()->json('data');
        $this->assertCount(1, $json);
        $this->assertCount(1, $json[0]['items']);
        $this->assertSame('Roll', $json[0]['items'][0]['nombre']);
        $this->assertSame('Mesa 1', $json[0]['etiqueta']);

        $this->actingAs($cocina, 'sanctum')->getJson('/api/kds/barra')->assertForbidden();
        $this->mover($cocina, $this->item($p, 'barra'), 'preparando')->assertForbidden();
        $this->assertSame('pendiente', $this->item($p, 'barra')->fresh()->estado);
    }

    public function test_barra_no_ve_ni_mueve_cocina(): void
    {
        $p = $this->pedidoMesa();
        $barra = $this->user('barra');

        $this->actingAs($barra, 'sanctum')->getJson('/api/kds/cocina')->assertForbidden();
        $this->mover($barra, $this->item($p, 'cocina'), 'preparando')->assertForbidden();
        $this->mover($barra, $this->item($p, 'barra'), 'preparando')->assertOk();
    }

    #[DataProvider('rolesSinKds')]
    public function test_otros_roles_reciben_403(string $role): void
    {
        $p = $this->pedidoMesa();
        $u = $this->user($role);

        $this->actingAs($u, 'sanctum')->getJson('/api/kds/cocina')->assertForbidden();
        $this->actingAs($u, 'sanctum')->getJson('/api/kds/barra')->assertForbidden();
        $this->mover($u, $this->item($p, 'cocina'), 'preparando')->assertForbidden();
        $this->actingAs($u, 'sanctum')->patchJson("/api/kds/productos/{$this->roll->id}/agotado", ['agotado' => true, 'estacion' => 'cocina'])->assertForbidden();
    }

    public static function rolesSinKds(): array
    {
        return [['oficina'], ['cliente']];
    }

    public function test_mesero_puede_operar_kds_cocina_pero_no_barra(): void
    {
        $p = $this->pedidoMesa();
        $mesero = $this->user('mesero');

        $this->actingAs($mesero, 'sanctum')->getJson('/api/kds/cocina')->assertOk();
        $this->actingAs($mesero, 'sanctum')->getJson('/api/kds/barra')->assertForbidden();
        $this->mover($mesero, $this->item($p, 'cocina'), 'preparando')->assertOk();
        $this->assertSame('en_preparacion', $p->fresh()->estado);
    }

    public function test_sin_sesion_es_401(): void
    {
        $this->getJson('/api/kds/cocina')->assertUnauthorized();
    }

    public function test_sincroniza_pedido_a_en_preparacion_y_a_listo(): void
    {
        $p = $this->pedidoMesa();
        $cocina = $this->user('cocina');
        $barra = $this->user('barra');
        $this->assertSame('confirmado', $p->estado);

        $this->mover($cocina, $this->item($p, 'cocina'), 'preparando')->assertOk();
        $this->assertSame('en_preparacion', $p->fresh()->estado);

        // Barra trabaja con comanda impresa: al terminar cocina, el pedido pasa a listo aunque barra siga pendiente.
        $this->mover($cocina, $this->item($p, 'cocina'), 'listo')->assertOk()->assertJsonPath('pedido_estado', 'listo');
        $this->assertSame('listo', $p->fresh()->estado);
        $this->assertNotNull($p->fresh()->listo_at);

        // Un clic en barra sobre un pedido ya listo no lo regresa a preparación.
        $this->mover($barra, $this->item($p, 'barra'), 'preparando')->assertOk()->assertJsonPath('pedido_estado', 'listo');
        $this->assertSame('listo', $p->fresh()->estado);

        // Deshacer el último de cocina regresa el pedido a preparación.
        $this->mover($cocina, $this->item($p, 'cocina'), 'preparando')->assertOk();
        $this->assertSame('en_preparacion', $p->fresh()->estado);
    }

    public function test_solo_un_paso_a_la_vez(): void
    {
        $p = $this->pedidoMesa();

        $this->mover($this->user('cocina'), $this->item($p, 'cocina'), 'listo')->assertUnprocessable();
    }

    public function test_cambiar_un_item_cambia_la_version_del_polling(): void
    {
        $p = $this->pedidoMesa();
        $antes = PedidoVersion::current();

        $this->mover($this->user('cocina'), $this->item($p, 'cocina'), 'preparando')->assertOk();
        $this->assertNotSame($antes, PedidoVersion::current());

        $actual = PedidoVersion::current();
        // Un cambio solo en el ítem (sin tocar el pedido) también avisa.
        $this->item($p, 'cocina')->update(['notas_item' => 'extra']);
        $this->assertNotSame($actual, PedidoVersion::current());

        $v = PedidoVersion::current();
        $this->actingAs($this->user('cocina'), 'sanctum')->getJson("/api/kds/cocina?version={$v}")
            ->assertOk()->assertJsonPath('unchanged', true);
    }

    public function test_el_resource_no_expone_precios_ni_datos_personales(): void
    {
        $oficina = $this->user('oficina');
        $resp = $this->actingAs($oficina, 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'llamada',
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Juan Pérez Secreto',
            'cliente_telefono' => '2821234567',
            'cliente_email' => 'secreto@example.com',
            'direccion_calle' => 'Calle Privada 99',
            'direccion_colonia' => 'Colonia Oculta',
            'zona_id' => 'centro',
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $this->roll->id, 'cantidad' => 1]],
            'idempotency_key' => (string) Str::uuid(),
        ]);
        if ($resp->status() === 422) {
            // Sin zonas configuradas: se prueba con pedido para recoger.
            $resp = $this->actingAs($oficina, 'sanctum')->postJson('/api/staff/pedidos', [
                'canal_origen' => 'llamada', 'tipo_entrega' => 'recoger',
                'cliente_nombre' => 'Juan Pérez Secreto', 'cliente_telefono' => '2821234567',
                'cliente_email' => 'secreto@example.com', 'metodo_pago' => 'efectivo',
                'items' => [['producto_id' => $this->roll->id, 'cantidad' => 1]],
                'idempotency_key' => (string) Str::uuid(),
            ]);
        }
        $resp->assertCreated();

        $raw = $this->actingAs($this->user('cocina'), 'sanctum')->getJson('/api/kds/cocina')->assertOk()->getContent();

        foreach (['Secreto', '2821234567', 'secreto@example.com', 'Calle Privada', 'Colonia Oculta', 'precio', 'subtotal', 'total', 'telefono', 'email', 'direccion'] as $prohibido) {
            $this->assertStringNotContainsStringIgnoringCase($prohibido, $raw);
        }
        $this->assertStringContainsString('POP-', $raw);
    }

    public function test_86_solo_en_su_estacion(): void
    {
        $cocina = $this->user('cocina');
        $barra = $this->user('barra');

        $this->actingAs($cocina, 'sanctum')->patchJson("/api/kds/productos/{$this->cerveza->id}/agotado", ['agotado' => true, 'estacion' => 'cocina'])->assertForbidden();
        $this->actingAs($cocina, 'sanctum')->patchJson("/api/kds/productos/{$this->cerveza->id}/agotado", ['agotado' => true, 'estacion' => 'barra'])->assertForbidden();
        $this->assertTrue($this->cerveza->fresh()->disponible);

        $this->actingAs($cocina, 'sanctum')->patchJson("/api/kds/productos/{$this->roll->id}/agotado", ['agotado' => true, 'estacion' => 'cocina'])
            ->assertOk()->assertJsonPath('agotado', true);
        $this->assertFalse($this->roll->fresh()->disponible);

        $this->actingAs($barra, 'sanctum')->patchJson("/api/kds/productos/{$this->cerveza->id}/agotado", ['agotado' => true, 'estacion' => 'barra'])->assertOk();
        $this->assertFalse($this->cerveza->fresh()->disponible);

        $lista = $this->actingAs($barra, 'sanctum')->getJson('/api/kds/barra/productos')->assertOk()->json('data');
        $this->assertSame(['Cerveza'], array_column($lista, 'nombre'));
    }

    public function test_item_agregado_por_items_service_entra_pendiente_con_estacion(): void
    {
        $p = $this->pedidoMesa();
        $p->update(['estado' => 'listo']);

        PedidoItemsService::agregar($p->id, [['producto_id' => $this->cerveza->id, 'cantidad' => 2]], $this->user('oficina'));

        $nuevo = $p->itemsRelation()->where('estacion', 'barra')->orderByDesc('id')->first();
        $this->assertSame('pendiente', $nuevo->estado);
        $this->assertSame(2, $p->itemsRelation()->where('estacion', 'barra')->count());
    }

    public function test_bebida_en_categoria_de_comida_va_a_barra(): void
    {
        $kill = Producto::create(['nombre' => 'Kill Tamarind', 'categoria' => 'Sushi', 'precio' => 120, 'disponible' => true, 'orden_en_linea' => false, 'estacion' => 'barra']);
        $coctel = Producto::create(['nombre' => 'Carajillo', 'categoria' => 'Sushi', 'precio' => 90, 'disponible' => true, 'orden_en_linea' => false, 'bar_type' => 'premium']);
        $forzadoCocina = Producto::create(['nombre' => 'Michelada Preparada', 'categoria' => 'Bebidas', 'precio' => 80, 'disponible' => true, 'orden_en_linea' => false, 'estacion' => 'cocina']);

        $resp = $this->actingAs($this->user('oficina'), 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [
                ['producto_id' => $kill->id, 'cantidad' => 1],
                ['producto_id' => $coctel->id, 'cantidad' => 1],
                ['producto_id' => $forzadoCocina->id, 'cantidad' => 1],
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
        $p = Pedido::findOrFail($resp->json('pedido.id'));

        $estaciones = $p->itemsRelation()->pluck('estacion', 'nombre_snapshot')->all();
        $this->assertSame('barra', $estaciones['Kill Tamarind']);
        $this->assertSame('barra', $estaciones['Carajillo']);
        $this->assertSame('cocina', $estaciones['Michelada Preparada']);

        $barra = array_column($this->actingAs($this->user('barra'), 'sanctum')->getJson('/api/kds/barra/productos')->assertOk()->json('data'), 'nombre');
        $this->assertContains('Kill Tamarind', $barra);
        $this->assertNotContains('Michelada Preparada', $barra);

        $cocina = array_column($this->actingAs($this->user('cocina'), 'sanctum')->getJson('/api/kds/cocina/productos')->assertOk()->json('data'), 'nombre');
        $this->assertNotContains('Kill Tamarind', $cocina);
        $this->assertContains('Michelada Preparada', $cocina);
    }

    public function test_admin_guarda_estacion_del_producto(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum')
            ->putJson("/api/admin/menu/{$this->roll->id}", ['kitchenStation' => 'barra'])
            ->assertSuccessful();
        $this->assertSame('barra', $this->roll->fresh()->estacion);
    }

    public function test_bebidas_calientes_van_a_barra2(): void
    {
        MenuCategoria::updateOrCreate(['slug' => 'calientes'], ['nombre' => 'Bebidas calientes', 'orden' => 3, 'activa' => true, 'estacion' => 'barra2']);
        $cafe = Producto::create(['nombre' => 'Capuchino', 'categoria' => 'Bebidas calientes', 'precio' => 50, 'disponible' => true, 'orden_en_linea' => false]);

        $resp = $this->actingAs($this->user('oficina'), 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [
                ['producto_id' => $cafe->id, 'cantidad' => 1],
                ['producto_id' => $this->cerveza->id, 'cantidad' => 1],
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
        $p = Pedido::findOrFail($resp->json('pedido.id'));

        $this->assertSame('Capuchino', $this->item($p, 'barra2')->nombre_snapshot);
        $this->assertSame('Cerveza', $this->item($p, 'barra')->nombre_snapshot);

        $barra = $this->user('barra');
        $lista = $this->actingAs($barra, 'sanctum')->getJson('/api/kds/barra2')->assertOk()->json('data');
        $this->assertSame(['Capuchino'], array_column($lista[0]['items'], 'nombre'));
        $this->actingAs($this->user('cocina'), 'sanctum')->getJson('/api/kds/barra2')->assertForbidden();

        $this->actingAs($this->user('oficina'), 'sanctum')->getJson("/api/staff/pedidos/{$p->id}/comanda/barra2")
            ->assertOk()->assertJsonCount(1, 'comanda.items')->assertJsonPath('comanda.items.0.nombre', 'Capuchino');
    }

    public function test_admin_puede_ambas_estaciones(): void
    {
        $p = $this->pedidoMesa();
        $admin = $this->user('admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/kds/cocina')->assertOk();
        $this->mover($admin, $this->item($p, 'barra'), 'preparando')->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Models\MenuCategoria;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\PedidoComanda;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComandasTest extends TestCase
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
        MenuCategoria::updateOrCreate(['slug' => 'bebidas'], ['nombre' => 'Bebidas', 'orden' => 2, 'activa' => true, 'estacion' => 'barra']);

        $this->roll = Producto::create(['nombre' => 'Roll', 'categoria' => 'Sushi', 'precio' => 100, 'disponible' => true, 'orden_en_linea' => true]);
        $this->cerveza = Producto::create(['nombre' => 'Cerveza', 'categoria' => 'Bebidas', 'precio' => 55, 'disponible' => true, 'orden_en_linea' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function como(string $role): static
    {
        $user = User::create([
            'name' => 'Persona '.ucfirst($role),
            'email' => $role.Str::random(6).'@comandas.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);

        return $this->actingAs($user, 'sanctum');
    }

    private function pedidoMesa(): Pedido
    {
        $resp = $this->como('oficina')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [
                ['producto_id' => $this->roll->id, 'cantidad' => 2, 'notas_item' => 'Sin ajonjolí'],
                ['producto_id' => $this->cerveza->id, 'cantidad' => 1],
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        return Pedido::findOrFail($resp->json('pedido.id'));
    }

    private function encender(): void
    {
        Setting::setGroup('pedidos', ['comandas_auto' => 'true']);
    }

    public function test_la_comanda_trae_solo_su_estacion_y_sin_precios(): void
    {
        $p = $this->pedidoMesa();

        $resp = $this->como('oficina')->getJson("/api/staff/pedidos/{$p->id}/comanda/cocina")->assertOk()
            ->assertJsonCount(1, 'comanda.items')
            ->assertJsonPath('comanda.items.0.nombre', 'Roll')
            ->assertJsonPath('comanda.items.0.cantidad', 2)
            ->assertJsonPath('comanda.items.0.notas', 'Sin ajonjolí')
            ->assertJsonPath('comanda.mesero', null)
            ->assertJsonPath('comanda.capturo', 'Persona Oficina')
            ->assertJsonPath('comanda.entrega', null);

        foreach (['precio', 'subtotal', 'total', 'Cerveza'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $resp->getContent());
        }
    }

    public function test_la_comanda_adicional_trae_solo_lo_agregado(): void
    {
        $p = $this->pedidoMesa();
        $this->como('oficina')->postJson("/api/staff/pedidos/{$p->id}/items", [
            'items' => [['producto_id' => $this->roll->id, 'cantidad' => 3]],
        ])->assertOk();

        $this->como('oficina')->getJson("/api/staff/pedidos/{$p->id}/comanda/cocina?ronda=2")->assertOk()
            ->assertJsonPath('comanda.adicional', true)
            ->assertJsonCount(1, 'comanda.items')
            ->assertJsonPath('comanda.items.0.cantidad', 3);
        $this->como('oficina')->getJson("/api/staff/pedidos/{$p->id}/comanda/barra?ronda=2")->assertNotFound();
    }

    public function test_la_impresion_automatica_se_reclama_una_sola_vez(): void
    {
        $this->encender();
        $p = $this->pedidoMesa();

        $this->como('oficina')->postJson('/api/staff/comandas/auto')->assertOk()->assertJsonCount(2, 'comandas');
        $this->como('oficina')->postJson('/api/staff/comandas/auto')->assertOk()->assertJsonCount(0, 'comandas');
        $this->assertSame(2, PedidoComanda::where('pedido_id', $p->id)->count());

        // Lo agregado después sale solo, como ADICIONAL.
        $this->como('oficina')->postJson("/api/staff/pedidos/{$p->id}/items", [
            'items' => [['producto_id' => $this->cerveza->id, 'cantidad' => 1]],
        ])->assertOk();
        $this->como('oficina')->postJson('/api/staff/comandas/auto')
            ->assertJsonCount(1, 'comandas')->assertJsonPath('comandas.0.adicional', true);
    }

    public function test_con_la_bandera_apagada_no_hay_impresion_automatica(): void
    {
        $this->pedidoMesa();

        $this->como('oficina')->postJson('/api/staff/comandas/auto')->assertOk()
            ->assertJsonPath('activo', false)->assertJsonCount(0, 'comandas');
        $this->assertSame(0, PedidoComanda::count());
        $this->getJson('/api/pedidos/config')->assertJsonPath('impresion.comandas_auto', false);
    }

    public function test_un_pedido_pendiente_no_se_imprime_y_la_impresion_manual_evita_la_automatica(): void
    {
        $this->encender();
        $p = $this->pedidoMesa();

        $p->update(['estado' => 'pendiente']);
        $this->como('oficina')->postJson('/api/staff/comandas/auto')->assertJsonCount(0, 'comandas');

        $p->update(['estado' => 'confirmado']);
        $this->como('mesero')->postJson("/api/staff/pedidos/{$p->id}/comanda/cocina/impresa")->assertOk();
        $this->como('mesero')->postJson("/api/staff/pedidos/{$p->id}/comanda/cocina/impresa")->assertOk();
        $this->assertSame(2, PedidoComanda::where('estacion', 'cocina')->firstOrFail()->impresiones);

        $this->como('oficina')->postJson('/api/staff/comandas/auto')
            ->assertJsonCount(1, 'comandas')->assertJsonPath('comandas.0.estacion', 'barra');
    }

    public function test_permisos_de_comandas_y_hoja_sr(): void
    {
        $p = $this->pedidoMesa();
        $comanda = "/api/staff/pedidos/{$p->id}/comanda";

        $this->como('cocina')->getJson("{$comanda}/cocina")->assertOk();
        $this->como('cocina')->getJson("{$comanda}/barra")->assertForbidden();
        $this->como('cocina')->postJson("{$comanda}/barra/impresa")->assertForbidden();
        $this->como('barra')->getJson("{$comanda}/barra")->assertOk();
        $this->como('cliente')->getJson("{$comanda}/cocina")->assertForbidden();

        foreach (['oficina', 'admin'] as $role) {
            $texto = $this->como($role)->getJson("/api/staff/pedidos/{$p->id}/hoja-sr")->assertOk()->json('texto');
            $this->assertStringContainsString('2 x Roll', $texto);
            $this->assertStringContainsString('Total: $255.00', $texto);
        }
        foreach (['mesero', 'cocina', 'barra', 'cliente'] as $role) {
            $this->como($role)->getJson("/api/staff/pedidos/{$p->id}/hoja-sr")->assertForbidden();
            $this->como($role)->postJson('/api/staff/comandas/auto')->assertForbidden();
        }
    }

    public function test_el_toggle_de_foodbooking_sigue_funcionando(): void
    {
        $this->getJson('/api/pedidos/config')->assertJsonPath('foodbooking.mostrar', true);

        $this->como('admin')->putJson('/api/admin/configuracion', [
            'group' => 'pedidos',
            'data' => ['mostrar_enlace_foodbooking' => 'false'],
        ])->assertOk();

        $this->getJson('/api/pedidos/config')->assertJsonPath('foodbooking.mostrar', false);
    }
}

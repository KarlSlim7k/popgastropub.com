<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\Evento;
use App\Models\Mesa;
use App\Models\MenuCategoria;
use App\Models\Producto;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\EventoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventosTest extends TestCase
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
            'name' => 'Nombre Apellido ' . ucfirst($role),
            'email' => $role . Str::random(6) . '@eventos.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function capturarPedido(): void
    {
        $this->actingAs($this->user('oficina'), 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [
                ['producto_id' => $this->roll->id, 'cantidad' => 1],
                ['producto_id' => $this->cerveza->id, 'cantidad' => 1],
            ],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
    }

    public function test_nuevo_pedido_avisa_al_tablero_y_a_cada_estacion(): void
    {
        $this->capturarPedido();

        $this->assertSame(1, Evento::where('tipo', 'pedido_nuevo')->count());
        $estaciones = Evento::where('tipo', 'comanda')->get()->pluck('data.estacion')->sort()->values()->all();
        $this->assertSame(['barra', 'cocina'], $estaciones);

        $cocina = $this->actingAs($this->user('cocina'), 'sanctum')->getJson('/api/eventos')->assertOk()->json('data');
        $this->assertSame(['comanda'], array_column($cocina, 'tipo'));
        $this->assertSame('cocina', $cocina[0]['data']['estacion']);
    }

    public function test_cada_rol_solo_ve_sus_eventos(): void
    {
        EventoService::emitir('factura', ['admin'], 'Factura nueva', null, null, [], null, false);
        EventoService::emitir('comanda', ['barra'], 'Comanda', null, null, [], null, false);

        $this->actingAs($this->user('mesero'), 'sanctum')->getJson('/api/eventos')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->user('admin'), 'sanctum')->getJson('/api/eventos')->assertJsonCount(1, 'data');
        $this->actingAs($this->user('barra'), 'sanctum')->getJson('/api/eventos')->assertJsonCount(1, 'data');
    }

    public function test_evento_dirigido_solo_lo_ve_su_usuario(): void
    {
        $a = $this->user('cliente');
        $b = $this->user('cliente');
        EventoService::emitir('pedido_estado', [], 'Tu pedido', null, null, [], $a->id, false);

        $this->actingAs($a, 'sanctum')->getJson('/api/eventos')->assertJsonCount(1, 'data');
        $this->actingAs($b, 'sanctum')->getJson('/api/eventos')->assertJsonCount(0, 'data');
    }

    public function test_since_devuelve_solo_los_nuevos_y_marca_inicial(): void
    {
        $admin = $this->user('admin');
        $e1 = EventoService::emitir('reserva', ['admin'], 'Uno', null, null, [], null, false);

        $r = $this->actingAs($admin, 'sanctum')->getJson('/api/eventos')->assertOk();
        $this->assertTrue($r->json('inicial'));
        $this->assertSame($e1->id, $r->json('ultimo_id'));

        $r = $this->actingAs($admin, 'sanctum')->getJson('/api/eventos?since=' . $e1->id)->assertOk();
        $this->assertFalse($r->json('inicial'));
        $this->assertCount(0, $r->json('data'));

        $e2 = EventoService::emitir('reserva', ['admin'], 'Dos', null, null, [], null, false);
        $r = $this->actingAs($admin, 'sanctum')->getJson('/api/eventos?since=' . $e1->id)->assertOk();
        $this->assertSame([$e2->id], array_column($r->json('data'), 'id'));
    }

    public function test_requiere_sesion(): void
    {
        $this->getJson('/api/eventos')->assertUnauthorized();
    }

    public function test_purgar_elimina_eventos_viejos(): void
    {
        $viejo = EventoService::emitir('info', ['admin'], 'Viejo', null, null, [], null, false);
        $viejo->forceFill(['created_at' => now()->subDays(8)])->save();
        EventoService::emitir('info', ['admin'], 'Nuevo', null, null, [], null, false);

        $this->assertSame(1, EventoService::purgar());
        $this->assertSame(1, Evento::count());
    }

    public function test_evento_envia_push_a_los_roles_destino(): void
    {
        $admin = $this->user('admin');
        $mesero = $this->user('mesero');
        foreach ([$admin, $mesero] as $u) {
            PushSubscription::create(['user_id' => $u->id, 'endpoint' => 'https://push.test/' . $u->id, 'p256dh' => 'k', 'auth' => 'a']);
        }

        EventoService::emitir('factura', ['admin'], 'Factura nueva', 'X', '/admin/facturacion');

        Queue::assertPushed(SendPushNotification::class, function ($job) use ($admin) {
            return count($job->subscriptions) === 1
                && $job->subscriptions[0]['endpoint'] === 'https://push.test/' . $admin->id
                && $job->data['url'] === '/admin/facturacion'
                && $job->data['tag'] === 'factura';
        });
    }
}

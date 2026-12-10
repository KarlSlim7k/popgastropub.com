<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepartidorFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setGroup('pedidos', [
            'recepcion_activa' => 'true',
            'zonas_envio' => [
                [
                    'id' => 'zona-perote-centro',
                    'nombre' => 'Perote Centro',
                    'minimo_pedido' => 0,
                    'costo_envio' => 0,
                    'activa' => true,
                ],
            ],
        ]);
    }

    public function test_access_control_and_full_repartidor_delivery_flow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));

        $oficina = User::create([
            'name' => 'Oficina POP',
            'email' => 'oficina-rep@test.com',
            'password' => bcrypt('password123'),
            'role' => 'oficina',
        ]);

        $repartidor = User::create([
            'name' => 'Carlos Moto',
            'email' => 'repartidor@test.com',
            'password' => bcrypt('password123'),
            'role' => 'repartidor',
            'phone' => '2821002030',
        ]);

        $cliente = User::create([
            'name' => 'Cliente Test',
            'email' => 'cliente-rep@test.com',
            'password' => bcrypt('password123'),
            'role' => 'cliente',
        ]);

        $producto = Producto::create([
            'nombre' => 'Roll Dragón',
            'categoria' => 'Sushi clásico',
            'precio' => 150.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $createResp = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'domicilio',
            'cliente_nombre' => 'Ana López',
            'cliente_telefono' => '2825551122',
            'zona_id' => 'zona-perote-centro',
            'ubicacion_lat' => 19.563000,
            'ubicacion_lng' => -97.242000,
            'metodo_pago' => 'efectivo',
            'pago_con' => 200.00,
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();

        $folio = $createResp->json('pedido.folio');
        $trackingToken = $createResp->json('tracking_token');
        $pedido = Pedido::where('folio', $folio)->firstOrFail();

        // Cliente no puede usar endpoints de repartidor ni oficina
        $this->actingAs($cliente, 'sanctum')->getJson('/api/repartidor/pedidos')->assertStatus(403);
        $this->actingAs($cliente, 'sanctum')->getJson('/api/oficina/repartidores')->assertStatus(403);

        // Oficina lista repartidores y asigna al pedido
        $this->actingAs($oficina, 'sanctum')
            ->getJson('/api/oficina/repartidores')
            ->assertOk()
            ->assertJsonFragment(['id' => $repartidor->id, 'nombre' => 'Carlos Moto']);

        $this->actingAs($oficina, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/repartidor", [
                'repartidor_id' => $repartidor->id,
            ])
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.id', $repartidor->id);

        // Avanzar pedido a 'listo'
        foreach (['confirmado', 'en_preparacion', 'listo'] as $estado) {
            $this->actingAs($oficina, 'sanctum')
                ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => $estado])
                ->assertOk();
        }

        // Repartidor ve su pedido asignado y guarda push token
        $this->actingAs($repartidor, 'sanctum')
            ->postJson('/api/repartidor/push-token', ['token' => 'ExponentPushToken[test123]'])
            ->assertOk();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson('/api/repartidor/pedidos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.folio', $folio);

        // Repartidor inicia ruta ('en_camino') y envía ubicación
        $this->actingAs($repartidor, 'sanctum')
            ->patchJson("/api/repartidor/pedidos/{$pedido->id}/estado", ['estado' => 'en_camino'])
            ->assertOk()
            ->assertJsonPath('pedido.estado', 'en_camino');

        $this->actingAs($repartidor, 'sanctum')
            ->postJson('/api/repartidor/ubicacion', ['lat' => 19.561234, 'lng' => -97.240567])
            ->assertOk()
            ->assertJsonPath('pedidos_actualizados', 1);

        // Cliente ve ubicación del repartidor mientras está 'en_camino'
        $this->getJson("/api/pedidos/seguimiento/{$folio}?token={$trackingToken}")
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.nombre', 'Carlos Moto')
            ->assertJsonPath('pedido.repartidor_ubicacion.lat', 19.561234);

        // Repartidor marca 'entregado' y deja de exponerse su ubicación al cliente
        $this->actingAs($repartidor, 'sanctum')
            ->patchJson("/api/repartidor/pedidos/{$pedido->id}/estado", ['estado' => 'entregado'])
            ->assertOk()
            ->assertJsonPath('pedido.estado', 'entregado');

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/pedidos/seguimiento/{$folio}?token={$trackingToken}")
            ->assertOk()
            ->assertJsonPath('pedido.repartidor_ubicacion', null);

        Carbon::setTestNow();
    }
}

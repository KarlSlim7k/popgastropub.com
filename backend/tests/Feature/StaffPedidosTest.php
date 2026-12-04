<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffPedidosTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;
    private User $mesero;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setGroup('pedidos', [
            'recepcion_activa' => 'true',
            'tiempo_estimado_domicilio_min' => '40',
            'tiempo_estimado_recoger_min' => '20',
        ]);

        $this->cliente = User::create([
            'name' => 'Cliente Test',
            'email' => 'cliente-staff-ped@test.com',
            'password' => bcrypt('password'),
            'role' => 'cliente',
        ]);

        $this->mesero = User::create([
            'name' => 'Mesero Test',
            'email' => 'mesero-staff-ped@test.com',
            'password' => bcrypt('password'),
            'role' => 'mesero',
        ]);

        $this->admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-staff-ped@test.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
    }

    public function test_access_control_for_staff_pedidos(): void
    {
        $this->getJson('/api/staff/pedidos')->assertUnauthorized();
        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/staff/pedidos')->assertForbidden();
        $this->actingAs($this->mesero, 'sanctum')->getJson('/api/staff/pedidos')->assertOk();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/staff/pedidos')->assertOk();
    }

    public function test_buckets_poll_toggle_recepcion_and_print_logging(): void
    {
        $pedido = Pedido::create([
            'folio' => 'POP-ABC123',
            'tracking_token' => 'token123',
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente Test',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'estado' => 'pendiente',
            'subtotal' => 100.00,
            'total' => 100.00,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/staff/pedidos?bucket=pendiente')
            ->assertOk()
            ->assertJsonStructure(['data', 'counts' => ['pendiente', 'en_cocina', 'por_entregar', 'historial_hoy', 'all'], 'recepcion_activa', 'server_time'])
            ->assertJsonPath('counts.pendiente', 1);

        $this->actingAs($this->mesero, 'sanctum')
            ->getJson('/api/staff/pedidos/poll')
            ->assertOk()
            ->assertJsonPath('pending_count', 1);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/staff/pedidos/recepcion', ['recepcion_activa' => false])
            ->assertOk()
            ->assertJsonPath('recepcion_activa', false);

        $this->assertFalse(filter_var(Setting::getGroup('pedidos')['recepcion_activa'], FILTER_VALIDATE_BOOLEAN));

        $this->actingAs($this->mesero, 'sanctum')
            ->postJson("/api/staff/pedidos/{$pedido->id}/impreso")
            ->assertOk()
            ->assertJsonPath('pedido.impresiones_count', 1);

        $pedido->refresh();
        $this->assertSame(1, (int) $pedido->impresiones_count);
        $this->assertNotNull($pedido->impreso_at);
    }

    public function test_spei_comprobante_and_status_blocking_without_validation(): void
    {
        Storage::fake('local');
        $comprobantePath = UploadedFile::fake()->image('comprobante.jpg')->store('comprobantes_pedidos', 'local');

        $pedido = Pedido::create([
            'folio' => 'POP-SPEI01',
            'tracking_token' => 'tokenspei',
            'tipo_entrega' => 'domicilio',
            'zona_id' => 'zona-perote-centro',
            'direccion_calle' => 'Calle Principal',
            'cliente_nombre' => 'Cliente SPEI',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'transferencia',
            'estado_pago' => 'por_validar',
            'comprobante_path' => $comprobantePath,
            'estado' => 'listo',
            'subtotal' => 200.00,
            'total' => 200.00,
        ]);

        // Staff puede ver comprobante privado
        $this->actingAs($this->mesero, 'sanctum')
            ->get("/api/staff/pedidos/{$pedido->id}/comprobante")
            ->assertOk();

        // Bloqueado avanzar a en_camino o entregado sin validar SPEI
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'en_camino'])
            ->assertStatus(422);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'entregado'])
            ->assertStatus(422);

        // Validar SPEI
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/validar-pago")
            ->assertOk()
            ->assertJsonPath('pedido.estado_pago', 'pagado');

        $this->assertNotNull($pedido->fresh()->pago_validado_at);

        // Ahora permite avanzar a en_camino y entregado
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'en_camino'])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'entregado'])
            ->assertOk();
    }

    public function test_state_machine_rules_delivery_type_and_cancellation(): void
    {
        $pedidoRecoger = Pedido::create([
            'folio' => 'POP-REC01',
            'tracking_token' => 'tokenrec',
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente Recoger',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'estado' => 'listo',
            'subtotal' => 100.00,
            'total' => 100.00,
        ]);

        // Impide 'en_camino' cuando tipo_entrega === 'recoger'
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedidoRecoger->id}/status", ['estado' => 'en_camino'])
            ->assertStatus(422);

        $pedidoPendiente = Pedido::create([
            'user_id' => $this->cliente->id,
            'folio' => 'POP-CAN01',
            'tracking_token' => 'tokencan',
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente Cancel',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'estado' => 'pendiente',
            'subtotal' => 100.00,
            'total' => 100.00,
        ]);

        // Cancelación sin motivo -> 422
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedidoPendiente->id}/status", [
                'estado' => 'cancelado',
                'motivo_cancelacion' => '',
            ])
            ->assertStatus(422);

        // Cancelación con motivo válido -> 200 sin acreditar puntos
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedidoPendiente->id}/status", [
                'estado' => 'cancelado',
                'motivo_cancelacion' => 'Cliente canceló por tiempo de espera',
            ])
            ->assertOk();

        $pedidoPendiente->refresh();
        $this->assertSame('cancelado', $pedidoPendiente->estado);
        $this->assertNull($pedidoPendiente->puntos_acreditados_at);
        $this->assertSame(0, (int) $this->cliente->fresh()->points);
    }

    public function test_staff_can_toggle_disponibilidad_and_orden_en_linea_on_food_items(): void
    {
        $roll = Producto::create([
            'nombre' => 'Arrachera Roll',
            'categoria' => 'Sushi empanizado',
            'precio' => 95.00,
            'disponible' => true,
            'orden_en_linea' => true,
        ]);

        $this->actingAs($this->mesero, 'sanctum')
            ->getJson('/api/staff/menu?scope=all')
            ->assertOk()
            ->assertJsonFragment(['nombre' => 'Arrachera Roll']);

        $this->actingAs($this->mesero, 'sanctum')
            ->patchJson("/api/staff/menu/{$roll->id}/disponibilidad")
            ->assertOk()
            ->assertJsonPath('disponible', false);

        $this->actingAs($this->mesero, 'sanctum')
            ->patchJson("/api/staff/menu/{$roll->id}/orden-en-linea")
            ->assertOk()
            ->assertJsonPath('orden_en_linea', false);
    }

    public function test_admin_archives_and_deletes_only_finished_orders(): void
    {
        $pedido = Pedido::create([
            'folio' => 'POP-ARC001',
            'tracking_token' => 'tokenarc',
            'tipo_entrega' => 'recoger',
            'metodo_pago' => 'efectivo',
            'estado' => 'pendiente',
            'total' => 100,
        ]);
        $url = "/api/admin/pedidos/{$pedido->id}";

        $this->actingAs($this->mesero, 'sanctum')->deleteJson($url)->assertForbidden();
        $this->actingAs($this->admin, 'sanctum')->deleteJson($url)->assertStatus(422);
        $this->actingAs($this->admin, 'sanctum')->patchJson("{$url}/archivar", ['archivar' => true])->assertStatus(422);

        $pedido->update(['estado' => 'entregado']);

        $this->actingAs($this->admin, 'sanctum')->patchJson("{$url}/archivar", ['archivar' => true])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/staff/pedidos?bucket=all')
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('counts.all', 0)
            ->assertJsonPath('counts.archivados', 1);
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/staff/pedidos?bucket=archivados')
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->admin, 'sanctum')->patchJson("{$url}/archivar", ['archivar' => false])->assertOk();
        $this->assertNull($pedido->fresh()->archivado_at);

        $this->actingAs($this->admin, 'sanctum')->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('pedidos', ['id' => $pedido->id]);
    }
}

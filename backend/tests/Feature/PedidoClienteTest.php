<?php

namespace Tests\Feature;

use App\Jobs\SendFacturaToAccountant;
use App\Models\Factura;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PedidoClienteTest extends TestCase
{
    use RefreshDatabase;

    private function pedido(array $attributes = []): Pedido
    {
        return Pedido::create($attributes + [
            'folio' => 'POP-' . Str::upper(Str::random(6)),
            'tracking_token' => Str::random(64),
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Invitado',
            'cliente_telefono' => '2820000000',
            'subtotal' => 200,
            'total' => 200,
            'metodo_pago' => 'efectivo',
            'estado' => 'entregado',
        ]);
    }

    private function cliente(string $role = 'cliente'): User
    {
        return User::create([
            'name' => 'Usuario',
            'email' => Str::lower(Str::random(10)) . '@test.com',
            'password' => bcrypt('password'),
            'role' => $role,
            'points' => 0,
        ]);
    }

    private function claim(Pedido $pedido, ?string $token = null)
    {
        return $this->postJson('/api/pedidos/reclamar', [
            'pedidos' => [['folio' => $pedido->folio, 'token' => $token ?? $pedido->tracking_token]],
        ]);
    }

    public function test_guest_order_points_are_claimed_only_once(): void
    {
        $pedido = $this->pedido();
        $user = $this->cliente();
        Sanctum::actingAs($user);

        $this->claim($pedido)->assertOk()->assertJsonPath('puntos_acreditados', 20);
        $this->claim($pedido)->assertOk()->assertJsonPath('puntos_acreditados', 0);

        $this->assertSame(20, (int) $user->fresh()->points);

        Sanctum::actingAs($this->cliente());
        $this->claim($pedido)->assertOk()->assertJsonCount(0, 'reclamados');
        $this->assertSame($user->id, $pedido->fresh()->user_id);
    }

    public function test_claim_rejects_wrong_token_expired_and_cancelled_orders(): void
    {
        Sanctum::actingAs($this->cliente());

        $this->claim($this->pedido(), 'token-incorrecto')->assertJsonCount(0, 'reclamados');
        $this->claim($this->pedido(['estado' => 'cancelado']))->assertJsonCount(0, 'reclamados');

        $viejo = $this->pedido();
        $viejo->forceFill(['created_at' => now()->subDays(Pedido::DIAS_PARA_RECLAMAR + 1)])->save();
        $this->claim($viejo)->assertJsonCount(0, 'reclamados');
    }

    public function test_claiming_undelivered_order_links_it_without_points(): void
    {
        $pedido = $this->pedido(['estado' => 'en_preparacion']);
        $user = $this->cliente();
        Sanctum::actingAs($user);

        $this->claim($pedido)->assertJsonPath('reclamados.0.pendiente_entrega', true);

        $this->assertSame($user->id, $pedido->fresh()->user_id);
        $this->assertNull($pedido->fresh()->puntos_acreditados_at);
    }

    public function test_owner_can_invoice_delivered_order_once(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->cliente();
        $pedido = $this->pedido(['user_id' => $user->id, 'cliente_nombre' => 'José (Ñ)']);
        $datos = [
            'rfc' => 'XAXX010101000',
            'razon_social' => 'PUBLICO',
            'regimen_fiscal' => '616',
            'codigo_postal' => '91270',
            'uso_cfdi' => 'S01',
            'email' => 'cliente@example.com',
        ];

        Sanctum::actingAs($this->cliente());
        $this->postJson("/api/pedidos/{$pedido->folio}/factura", $datos)->assertNotFound();

        Sanctum::actingAs($user);
        $this->postJson("/api/pedidos/{$pedido->folio}/factura", $datos)->assertCreated();
        $this->postJson("/api/pedidos/{$pedido->folio}/factura", $datos)->assertStatus(409);

        $factura = Factura::sole();
        $this->assertSame($pedido->id, $factura->pedido_id);
        $this->assertStringStartsWith('%PDF-1.4', Storage::disk('local')->get($factura->ticket_path));
        Queue::assertPushed(SendFacturaToAccountant::class, 1);
    }

    public function test_claim_link_is_sent_only_to_staff_for_guest_orders(): void
    {
        $invitado = $this->pedido(['estado' => 'pendiente']);
        $this->pedido(['estado' => 'pendiente', 'user_id' => $this->cliente()->id]);

        $this->getJson("/api/pedidos/seguimiento/{$invitado->folio}?token={$invitado->tracking_token}")
            ->assertOk()
            ->assertJsonMissingPath('pedido.reclamo');

        Sanctum::actingAs($this->cliente('mesero'));
        $data = collect($this->getJson('/api/staff/pedidos')->assertOk()->json('data'));

        $this->assertCount(1, $data->whereNotNull('reclamo'));
        $reclamo = $data->firstWhere('folio', $invitado->folio)['reclamo'];
        $this->assertStringContainsString("/pedido/{$invitado->folio}/recibo?t={$invitado->tracking_token}", $reclamo['url']);
        $this->assertSame(20, $reclamo['puntos']);
    }

    public function test_pos_board_skips_queries_until_an_order_changes(): void
    {
        $pedido = $this->pedido(['estado' => 'pendiente']);
        Sanctum::actingAs($this->cliente('admin'));

        $version = $this->getJson('/api/staff/pedidos')->assertOk()->json('version');
        $this->getJson("/api/staff/pedidos?version={$version}")->assertJsonPath('unchanged', true);

        $pedido->update(['estado' => 'confirmado']);

        $this->getJson("/api/staff/pedidos?version={$version}")->assertJsonMissingPath('unchanged')->assertJsonStructure(['data']);
    }
}

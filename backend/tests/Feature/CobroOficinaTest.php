<?php

namespace Tests\Feature;

use App\Events\PedidoCobrado;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CobroOficinaTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bandera(true);
    }

    private function bandera(bool $on): void
    {
        Setting::setGroup('pedidos', ['cobro_oficina' => $on ? 'true' : 'false', 'recepcion_activa' => 'true']);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Cobro',
            'email' => $role.Str::random(8).'@cobro.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function pedido(array $extra = []): Pedido
    {
        return Pedido::create($extra + [
            'folio' => 'POP-C'.(++$this->seq).strtoupper(Str::random(4)),
            'tracking_token' => Str::random(64),
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente',
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
            'estado' => 'listo',
            'subtotal' => 300,
            'total' => 300,
        ]);
    }

    private function pagar(User $user, Pedido $pedido, array $body)
    {
        return $this->actingAs($user, 'sanctum')->postJson("/api/oficina/pedidos/{$pedido->id}/pagos", $body + [
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_pago_parcial_y_mixto_suman_exacto_y_cobran_una_vez(): void
    {
        Event::fake([PedidoCobrado::class]);
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();

        $this->pagar($oficina, $pedido, ['metodo' => 'efectivo', 'monto' => 100, 'recibido' => 200])
            ->assertCreated()
            ->assertJsonPath('pago.cambio', 100)
            ->assertJsonPath('pedido.saldo', 200);
        $this->assertNull($pedido->fresh()->cobrado_at);
        $this->assertSame('pendiente', $pedido->fresh()->estado_pago);
        Event::assertNotDispatched(PedidoCobrado::class);

        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 200])
            ->assertCreated()
            ->assertJsonPath('pedido.saldo', 0)
            ->assertJsonPath('pedido.estado_pago', 'pagado');

        $fresh = $pedido->fresh();
        $this->assertSame('pagado', $fresh->estado_pago);
        $this->assertNotNull($fresh->cobrado_at);
        $this->assertSame($oficina->id, (int) $fresh->cobrado_por_user_id);
        $this->assertEquals(300.00, (float) $fresh->pagos()->sum('monto'));
        Event::assertDispatchedTimes(PedidoCobrado::class, 1);
    }

    public function test_sobrepago_es_422_y_no_guarda_nada(): void
    {
        $pedido = $this->pedido();
        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 300.01])
            ->assertStatus(422)->assertJsonValidationErrors('monto');

        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 100])->assertCreated();
        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 200.01])
            ->assertStatus(422)->assertJsonValidationErrors('monto');
        $this->assertSame(1, Pago::count());
    }

    public function test_efectivo_calcula_cambio_en_servidor_y_exige_recibido(): void
    {
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();

        $this->pagar($oficina, $pedido, ['metodo' => 'efectivo', 'monto' => 300])
            ->assertStatus(422)->assertJsonValidationErrors('recibido');
        $this->pagar($oficina, $pedido, ['metodo' => 'efectivo', 'monto' => 300, 'recibido' => 299.99])
            ->assertStatus(422)->assertJsonValidationErrors('recibido');

        // Un "cambio" enviado en el body se ignora.
        $this->pagar($oficina, $pedido, ['metodo' => 'efectivo', 'monto' => 275.50, 'recibido' => 300, 'cambio' => 999])
            ->assertCreated()
            ->assertJsonPath('pago.cambio', 24.5);
    }

    public function test_transferencia_sin_referencia_es_422_y_con_referencia_valida_spei(): void
    {
        $pedido = $this->pedido(['metodo_pago' => 'transferencia', 'estado_pago' => 'por_validar']);
        $oficina = $this->user('oficina');

        $this->pagar($oficina, $pedido, ['metodo' => 'transferencia', 'monto' => 300])
            ->assertStatus(422)->assertJsonValidationErrors('referencia');

        $this->pagar($oficina, $pedido, ['metodo' => 'transferencia', 'monto' => 300, 'referencia' => 'CLAVE123'])
            ->assertCreated();
        $fresh = $pedido->fresh();
        $this->assertNotNull($fresh->pago_validado_at);
        $this->assertSame('CLAVE123', $fresh->transferencia_referencia);
    }

    public function test_misma_idempotency_key_da_un_solo_pago(): void
    {
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();
        $key = (string) Str::uuid();

        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 100, 'idempotency_key' => $key])->assertCreated();
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 100, 'idempotency_key' => $key])->assertOk();

        $this->assertSame(1, Pago::count());

        // La clave de otro pedido no se puede reutilizar.
        $otro = $this->pedido();
        $this->pagar($oficina, $otro, ['metodo' => 'terminal', 'monto' => 100, 'idempotency_key' => $key])
            ->assertStatus(422);
    }

    public function test_reintento_tras_cobrar_devuelve_el_pago_y_no_repite_el_evento(): void
    {
        Event::fake([PedidoCobrado::class]);
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();
        $key = (string) Str::uuid();

        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 300, 'idempotency_key' => $key])->assertCreated();
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 300, 'idempotency_key' => $key])->assertOk();
        // Con otra clave, el pedido ya cobrado se rechaza.
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 1])->assertStatus(422);

        Event::assertDispatchedTimes(PedidoCobrado::class, 1);
        $this->assertSame(1, Pago::count());
    }

    public function test_pedido_cancelado_no_se_cobra(): void
    {
        $pedido = $this->pedido(['estado' => 'cancelado']);
        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 10])->assertStatus(422);
    }

    public function test_con_bandera_apagada_no_se_cobra_y_entregado_marca_pagado(): void
    {
        $this->bandera(false);
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();

        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 100])->assertStatus(422);

        $this->actingAs($oficina, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'entregado'])->assertOk();
        $this->assertSame('pagado', $pedido->fresh()->estado_pago);
    }

    public function test_con_bandera_encendida_entregar_no_marca_pagado(): void
    {
        $pedido = $this->pedido();
        $this->actingAs($this->user('oficina'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'entregado'])->assertOk();

        $this->assertSame('pendiente', $pedido->fresh()->estado_pago);
        $this->assertNull($pedido->fresh()->cobrado_at);
    }

    public function test_spei_con_bandera_crea_el_pago_por_el_saldo(): void
    {
        $oficina = $this->user('oficina');
        $pedido = $this->pedido(['metodo_pago' => 'transferencia', 'estado_pago' => 'por_validar']);
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 50])->assertCreated();

        $this->actingAs($oficina, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/validar-pago", ['referencia' => 'ABC'])
            ->assertOk()
            ->assertJsonPath('pedido.estado_pago', 'pagado');

        $spei = Pago::where('metodo', 'transferencia')->firstOrFail();
        $this->assertEquals(250.00, (float) $spei->monto);
        $this->assertNotNull($pedido->fresh()->pago_validado_at);
        $this->assertNotNull($pedido->fresh()->cobrado_at);

        // Validar de nuevo no duplica.
        $this->actingAs($oficina, 'sanctum')->patchJson("/api/staff/pedidos/{$pedido->id}/validar-pago")->assertOk();
        $this->assertSame(2, Pago::count());
    }

    public function test_spei_con_bandera_apagada_conserva_el_comportamiento_anterior(): void
    {
        $this->bandera(false);
        $pedido = $this->pedido(['metodo_pago' => 'transferencia', 'estado_pago' => 'por_validar']);

        $this->actingAs($this->user('mesero'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/validar-pago")
            ->assertOk()->assertJsonPath('pedido.estado_pago', 'pagado');

        $this->assertSame(0, Pago::count());
    }

    public function test_cancelar_pedido_con_pagos_solo_lo_hace_admin(): void
    {
        $pedido = $this->pedido();
        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $body = ['estado' => 'cancelado', 'motivo_cancelacion' => 'Error'];

        foreach (['mesero', 'oficina'] as $rol) {
            $this->actingAs($this->user($rol), 'sanctum')
                ->patchJson("/api/staff/pedidos/{$pedido->id}/status", $body)->assertForbidden();
        }
        $this->assertSame('listo', $pedido->fresh()->estado);

        $this->actingAs($this->user('admin'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", $body)->assertOk();
        $this->assertSame('cancelado', $pedido->fresh()->estado);
    }

    public function test_cancelar_sin_pagos_sigue_permitido_para_oficina(): void
    {
        $pedido = $this->pedido();
        $this->actingAs($this->user('oficina'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'cancelado', 'motivo_cancelacion' => 'Cliente'])
            ->assertOk();
    }

    public function test_destroy_con_pagos_es_422_y_archivar_funciona(): void
    {
        $pedido = $this->pedido(['estado' => 'entregado']);
        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $admin = $this->user('admin');

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/pedidos/{$pedido->id}")->assertStatus(422);
        $this->assertNotNull(Pedido::find($pedido->id));

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/pedidos/{$pedido->id}/archivar", ['archivar' => true])->assertOk();
    }

    public function test_anular_un_pago_reabre_el_saldo_y_solo_el_admin_puede(): void
    {
        $oficina = $this->user('oficina');
        $pedido = $this->pedido();
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $pago = Pago::firstOrFail();

        foreach (['oficina', 'mesero', 'cliente'] as $rol) {
            $this->actingAs($this->user($rol), 'sanctum')
                ->patchJson("/api/admin/pagos/{$pago->id}/anular")->assertForbidden();
        }

        $this->actingAs($this->user('admin'), 'sanctum')
            ->patchJson("/api/admin/pagos/{$pago->id}/anular", ['motivo' => 'Error de captura'])
            ->assertOk()
            ->assertJsonPath('pedido.saldo', 300)
            ->assertJsonPath('pedido.estado_pago', 'pendiente');

        $fresh = $pedido->fresh();
        $this->assertNull($fresh->cobrado_at);
        $this->assertNotNull($pago->fresh()->anulado_at);

        $this->actingAs($this->user('admin'), 'sanctum')
            ->patchJson("/api/admin/pagos/{$pago->id}/anular")->assertStatus(422);

        // El saldo reabierto se puede volver a cobrar.
        $this->pagar($oficina, $pedido, ['metodo' => 'efectivo', 'monto' => 300, 'recibido' => 300])->assertCreated();
        $this->assertNotNull($pedido->fresh()->cobrado_at);
    }

    public static function rolesSinCobro(): array
    {
        return [['mesero'], ['cocina'], ['barra'], ['cliente']];
    }

    #[DataProvider('rolesSinCobro')]
    public function test_roles_sin_permiso_reciben_403_en_cobro(string $rol): void
    {
        $pedido = $this->pedido();
        $user = $this->user($rol);

        $this->pagar($user, $pedido, ['metodo' => 'terminal', 'monto' => 100])->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson("/api/oficina/pedidos/{$pedido->id}/pagos")->assertForbidden();
        $this->assertSame(0, Pago::count());
    }

    public function test_sin_sesion_es_401_y_admin_y_oficina_pueden_ver_pagos(): void
    {
        $pedido = $this->pedido();
        $this->getJson("/api/oficina/pedidos/{$pedido->id}/pagos")->assertUnauthorized();
        foreach (['oficina', 'admin'] as $rol) {
            $this->actingAs($this->user($rol), 'sanctum')
                ->getJson("/api/oficina/pedidos/{$pedido->id}/pagos")
                ->assertOk()->assertJsonPath('pedido.saldo', 300)->assertJsonPath('cobro_activo', true);
        }
    }

    public function test_body_malicioso_se_ignora(): void
    {
        $oficina = $this->user('oficina');
        $admin = $this->user('admin');
        $pedido = $this->pedido();

        $this->pagar($oficina, $pedido, [
            'metodo' => 'terminal', 'monto' => 100,
            'registrado_por_user_id' => $admin->id, 'pedido_id' => 9999, 'anulado_at' => now()->toDateTimeString(),
            'role' => 'admin', 'user_id' => $admin->id,
        ])->assertCreated();

        $pago = Pago::firstOrFail();
        $this->assertSame($oficina->id, (int) $pago->registrado_por_user_id);
        $this->assertSame($pedido->id, (int) $pago->pedido_id);
        $this->assertNull($pago->anulado_at);
    }

    public function test_puntos_del_cliente_con_bandera_al_cobrar_y_sin_bandera_al_entregar(): void
    {
        // Con bandera: entregar no acredita; cobrar sí (por el listener).
        $cliente = $this->user('cliente');
        $pedido = $this->pedido(['user_id' => $cliente->id, 'total' => 300]);

        $this->actingAs($this->user('oficina'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'entregado'])->assertOk();
        $this->assertNull($pedido->fresh()->puntos_acreditados_at);

        $this->pagar($this->user('oficina'), $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $this->assertNotNull($pedido->fresh()->puntos_acreditados_at);
        $this->assertGreaterThan(0, (int) $cliente->fresh()->points);

        // Sin bandera: al entregar, como antes.
        $this->bandera(false);
        $otro = $this->user('cliente');
        $pedido2 = $this->pedido(['user_id' => $otro->id, 'total' => 300]);
        $this->actingAs($this->user('oficina'), 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido2->id}/status", ['estado' => 'entregado'])->assertOk();
        $this->assertNotNull($pedido2->fresh()->puntos_acreditados_at);
    }

    public function test_anular_y_recobrar_no_duplica_puntos(): void
    {
        $cliente = $this->user('cliente');
        $pedido = $this->pedido(['user_id' => $cliente->id, 'total' => 300]);
        $oficina = $this->user('oficina');

        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $puntos = (int) $cliente->fresh()->points;

        // Los puntos ya acreditados no se revierten al anular, y recobrar no los repite.
        $this->actingAs($this->user('admin'), 'sanctum')->patchJson('/api/admin/pagos/'.Pago::firstOrFail()->id.'/anular')->assertOk();
        $this->assertSame($puntos, (int) $cliente->fresh()->points);
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 300])->assertCreated();
        $this->assertSame($puntos, (int) $cliente->fresh()->points);
    }

    public function test_listado_staff_incluye_saldo_cobrado_y_bandera(): void
    {
        $pedido = $this->pedido();
        $oficina = $this->user('oficina');
        $this->pagar($oficina, $pedido, ['metodo' => 'terminal', 'monto' => 120])->assertCreated();

        $this->actingAs($oficina, 'sanctum')->getJson('/api/staff/pedidos')
            ->assertOk()
            ->assertJsonPath('cobro_oficina', true)
            ->assertJsonPath('data.0.saldo', 180)
            ->assertJsonPath('data.0.cobrado_at', null)
            ->assertJsonCount(1, 'data.0.pagos');
    }
}

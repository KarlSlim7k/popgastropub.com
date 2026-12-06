<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\FacturaStatusLog;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class OficinaPanelTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::setGroup('pedidos', ['cobro_oficina' => 'true', 'recepcion_activa' => 'true']);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.Str::random(8).'@panel.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function pedido(array $extra = []): Pedido
    {
        return Pedido::create($extra + [
            'folio' => 'POP-P'.(++$this->seq).strtoupper(Str::random(4)),
            'tracking_token' => Str::random(64),
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente',
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
            'estado' => 'listo',
            'subtotal' => 100,
            'total' => 100,
        ]);
    }

    private function pago(Pedido $p, string $metodo, float $monto, bool $anulado = false): Pago
    {
        return Pago::create([
            'pedido_id' => $p->id,
            'metodo' => $metodo,
            'monto' => $monto,
            'idempotency_key' => (string) Str::uuid(),
            'anulado_at' => $anulado ? now() : null,
        ]);
    }

    private function factura(string $estado = 'recibida'): Factura
    {
        $u = $this->user('cliente');

        return Factura::create([
            'user_id' => $u->id, 'ticket_path' => 'x.jpg', 'rfc' => 'XAXX010101000',
            'razon_social' => 'Cliente SA', 'regimen_fiscal' => '601', 'codigo_postal' => '91270',
            'uso_cfdi' => 'G03', 'estado' => $estado,
        ]);
    }

    public static function rolesResumen(): array
    {
        return [
            'oficina' => ['oficina', 200], 'admin' => ['admin', 200],
            'mesero' => ['mesero', 403], 'cocina' => ['cocina', 403],
            'barra' => ['barra', 403], 'cliente' => ['cliente', 403],
        ];
    }

    #[DataProvider('rolesResumen')]
    public function test_permisos_de_resumen_y_alertas(string $rol, int $esperado): void
    {
        $u = $this->user($rol);
        $this->actingAs($u, 'sanctum')->getJson('/api/oficina/resumen')->assertStatus($esperado);
        $this->actingAs($u, 'sanctum')->getJson('/api/oficina/alertas')->assertStatus($esperado);
    }

    public function test_resumen_sin_sesion_da_401(): void
    {
        $this->getJson('/api/oficina/resumen')->assertStatus(401);
    }

    public function test_resumen_suma_pagos_mixtos_e_ignora_anulados(): void
    {
        $a = $this->pedido(['total' => 300, 'canal_origen' => 'mesa']);
        $this->pago($a, 'efectivo', 100);
        $this->pago($a, 'terminal', 200);
        $b = $this->pedido(['total' => 100, 'canal_origen' => 'whatsapp']);
        $this->pago($b, 'transferencia', 100);
        $c = $this->pedido(['total' => 500, 'canal_origen' => 'mesa']);
        $this->pago($c, 'efectivo', 500, true); // anulado: no cuenta

        PedidoItem::create(['pedido_id' => $a->id, 'nombre_snapshot' => 'Roll A', 'cantidad' => 3, 'precio_unitario' => 100, 'subtotal' => 300, 'precio_base' => 100, 'precio_opciones' => 0]);
        PedidoItem::create(['pedido_id' => $b->id, 'nombre_snapshot' => 'Roll B', 'cantidad' => 1, 'precio_unitario' => 100, 'subtotal' => 100, 'precio_base' => 100, 'precio_opciones' => 0]);
        $cancelado = $this->pedido(['estado' => 'cancelado', 'canal_origen' => 'mesa']);
        PedidoItem::create(['pedido_id' => $cancelado->id, 'nombre_snapshot' => 'Roll C', 'cantidad' => 9, 'precio_unitario' => 100, 'subtotal' => 900, 'precio_base' => 100, 'precio_opciones' => 0]);

        $r = $this->actingAs($this->user('oficina'), 'sanctum')->getJson('/api/oficina/resumen')->assertOk()->json();

        $this->assertEquals(400.0, $r['ventas_cobradas']);
        $this->assertSame(2, $r['pedidos_cobrados']);
        $this->assertEquals(200.0, $r['ticket_promedio']);

        $metodos = collect($r['por_metodo'])->keyBy('metodo');
        $this->assertEquals(100.0, $metodos['efectivo']['ventas']);
        $this->assertEquals(200.0, $metodos['terminal']['ventas']);
        $this->assertEquals(100.0, $metodos['transferencia']['ventas']);

        $canales = collect($r['por_canal'])->keyBy('canal');
        $this->assertEquals(300.0, $canales['mesa']['ventas']);
        $this->assertSame(2, $canales['mesa']['pedidos']); // a y c; el cancelado no cuenta
        $this->assertSame(1, $canales['whatsapp']['pedidos']);

        $nombres = collect($r['top_productos'])->pluck('nombre')->all();
        $this->assertSame(['Roll A', 'Roll B'], $nombres);
        $this->assertStringNotContainsString('cliente_telefono', json_encode($r));
    }

    public function test_resumen_respeta_rango_y_maximo_31_dias(): void
    {
        $u = $this->user('oficina');
        $viejo = $this->pedido();
        $this->pago($viejo, 'efectivo', 100)->forceFill(['created_at' => now()->subDays(5)])->save();

        $this->actingAs($u, 'sanctum')->getJson('/api/oficina/resumen')->assertOk()->assertJsonPath('ventas_cobradas', 0);

        $desde = now('America/Mexico_City')->subDays(6)->toDateString();
        $hasta = now('America/Mexico_City')->toDateString();
        $this->actingAs($u, 'sanctum')->getJson("/api/oficina/resumen?desde=$desde&hasta=$hasta")
            ->assertOk()->assertJsonPath('ventas_cobradas', 100);

        $largo = now('America/Mexico_City')->subDays(40)->toDateString();
        $this->actingAs($u, 'sanctum')->getJson("/api/oficina/resumen?desde=$largo&hasta=$hasta")->assertStatus(422);
    }

    public function test_alertas_por_tipo_y_limite(): void
    {
        $u = $this->user('oficina');
        Setting::setGroup('pedidos', ['cobro_oficina' => 'true', 'recepcion_activa' => 'false', 'alerta_por_cobrar_min' => '30']);

        $entregado = $this->pedido(['estado' => 'entregado', 'entregado_at' => now()->subHour()]);
        $spei = $this->pedido(['metodo_pago' => 'transferencia', 'comprobante_path' => 'c.jpg', 'estado' => 'confirmado']);
        $viejo = $this->pedido(['estado' => 'en_preparacion']);
        $viejo->forceFill(['created_at' => now()->subMinutes(45)])->save();
        $this->pedido(['estado' => 'en_preparacion']); // reciente: sin alerta
        $pagado = $this->pedido(['estado' => 'entregado', 'estado_pago' => 'pagado', 'cobrado_at' => now()]);

        $r = $this->actingAs($u, 'sanctum')->getJson('/api/oficina/alertas')->assertOk()->json('data');
        $tipos = collect($r)->pluck('tipo')->all();

        $this->assertSame(['recepcion_pausada', 'entregado_sin_cobrar', 'transferencia_sin_validar', 'por_cobrar_demora'], $tipos);
        $this->assertSame($entregado->id, $r[1]['pedido_id']);
        $this->assertSame($spei->id, $r[2]['pedido_id']);
        $this->assertSame($viejo->id, $r[3]['pedido_id']);
        $this->assertNotContains($pagado->id, collect($r)->pluck('pedido_id')->all());

        for ($i = 0; $i < 6; $i++) {
            $this->pedido(['estado' => 'entregado']);
        }
        $this->assertCount(5, $this->actingAs($u, 'sanctum')->getJson('/api/oficina/alertas')->json('data'));
    }

    public function test_sin_bandera_no_hay_alerta_de_entregado_sin_cobrar(): void
    {
        Setting::setGroup('pedidos', ['cobro_oficina' => 'false', 'recepcion_activa' => 'true']);
        $this->pedido(['estado' => 'entregado']);

        $r = $this->actingAs($this->user('oficina'), 'sanctum')->getJson('/api/oficina/alertas')->assertOk()->json('data');
        $this->assertSame([], $r);
    }

    public function test_umbral_de_minutos_es_configurable(): void
    {
        Setting::setGroup('pedidos', ['cobro_oficina' => 'true', 'recepcion_activa' => 'true', 'alerta_por_cobrar_min' => '10']);
        $p = $this->pedido(['estado' => 'listo']);
        $p->forceFill(['created_at' => now()->subMinutes(15)])->save();

        $r = $this->actingAs($this->user('oficina'), 'sanctum')->getJson('/api/oficina/alertas')->json('data');
        $this->assertSame('por_cobrar_demora', $r[0]['tipo']);
    }

    public function test_facturas_permisos_de_lectura_y_marcado(): void
    {
        $f = $this->factura();
        foreach (['mesero', 'cocina', 'barra', 'cliente'] as $rol) {
            $u = $this->user($rol);
            $this->actingAs($u, 'sanctum')->getJson('/api/oficina/facturas')->assertStatus(403);
            $this->actingAs($u, 'sanctum')->patchJson("/api/oficina/facturas/{$f->id}/enviada")->assertStatus(403);
        }
        $this->actingAs($this->user('oficina'), 'sanctum')->getJson('/api/oficina/facturas')->assertOk()->assertJsonPath('data.0.puede_marcar_enviada', true);
        $this->actingAs($this->user('oficina'), 'sanctum')->getJson("/api/oficina/facturas/{$f->id}")->assertOk()->assertJsonPath('estado', 'recibida');
    }

    public function test_oficina_marca_enviada_con_log_y_auditoria(): void
    {
        $f = $this->factura('en_proceso');
        $oficina = $this->user('oficina');

        $this->actingAs($oficina, 'sanctum')->patchJson("/api/oficina/facturas/{$f->id}/enviada")
            ->assertOk()->assertJsonPath('estado', 'enviada_contadores')->assertJsonPath('puede_marcar_enviada', false);

        $this->assertSame('enviada_contadores', $f->fresh()->estado);
        $log = FacturaStatusLog::where('factura_id', $f->id)->firstOrFail();
        $this->assertSame(['en_proceso', 'enviada_contadores', $oficina->id], [$log->from_status, $log->to_status, $log->user_id]);
        $this->assertSame(1, Activity::where('log_name', 'operativa')->where('event', 'factura.enviada_contadores')->count());

        // Repetir ya no es válido.
        $this->actingAs($oficina, 'sanctum')->patchJson("/api/oficina/facturas/{$f->id}/enviada")->assertStatus(422);
        $this->assertSame(1, FacturaStatusLog::where('factura_id', $f->id)->count());
    }

    public function test_oficina_no_puede_otras_transiciones(): void
    {
        $oficina = $this->user('oficina');
        $f = $this->factura('recibida');

        // La ruta de admin sigue vetada para oficina.
        $this->actingAs($oficina, 'sanctum')->patchJson("/api/admin/facturas/{$f->id}/status", ['estado' => 'completada'])->assertStatus(403);
        // Estados finales no se pueden "enviar".
        foreach (['completada', 'rechazada'] as $estado) {
            $g = $this->factura($estado);
            $this->actingAs($oficina, 'sanctum')->patchJson("/api/oficina/facturas/{$g->id}/enviada")->assertStatus(422);
            $this->assertSame($estado, $g->fresh()->estado);
        }
        $this->assertSame('recibida', $f->fresh()->estado);
    }

    public function test_admin_conserva_su_flujo_de_estado_de_factura(): void
    {
        $f = $this->factura();
        $this->actingAs($this->user('admin'), 'sanctum')
            ->patchJson("/api/admin/facturas/{$f->id}/status", ['estado' => 'completada', 'nota' => 'ok'])->assertOk();
        $this->assertSame('completada', $f->fresh()->estado);
        $this->assertSame('ok', FacturaStatusLog::where('factura_id', $f->id)->value('nota'));
    }
}

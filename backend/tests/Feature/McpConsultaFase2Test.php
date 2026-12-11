<?php

namespace Tests\Feature;

use App\Mail\ResumenDiarioMail;
use App\Models\Factura;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class McpConsultaFase2Test extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->usuario('admin');
        $this->token = $admin->createToken('mcp-consulta', ['mcp:read'])->plainTextToken;
    }

    private function usuario(string $role, array $extra = []): User
    {
        return User::create($extra + [
            'name' => ucfirst($role).' Prueba',
            'email' => $role.Str::random(8).'@fase2.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function llamar(string $tool, array $args = []): array
    {
        $r = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]])
            ->assertOk();

        return [json_decode($r->json('result.content.0.text'), true), (bool) $r->json('result.isError'), $r->json('result.content.0.text')];
    }

    public function test_todas_las_herramientas_nuevas_responden_sin_error(): void
    {
        $tools = ['pedidos_activos', 'estaciones_estado', 'productos_agotados', 'reservaciones', 'estado_local', 'menu_consulta',
            'promociones_metricas', 'configuracion_publica', 'clientes_top', 'clientes_inactivos', 'newsletter_resumen',
            'facturas_por_estado', 'facturas_atoradas'];

        foreach ($tools as $t) {
            [, $err, $texto] = $this->llamar($t);
            $this->assertFalse($err, "{$t}: {$texto}");
        }
        [, $err] = $this->llamar('cliente_buscar', ['texto' => 'abc']);
        $this->assertFalse($err);
    }

    public function test_agotados_y_menu(): void
    {
        Producto::create(['nombre' => 'Roll Agotado', 'categoria' => 'Rolls', 'precio' => 120, 'disponible' => false]);
        Producto::create(['nombre' => 'Roll Disponible', 'categoria' => 'Rolls', 'precio' => 130, 'disponible' => true]);

        [$a] = $this->llamar('productos_agotados');
        $this->assertSame(1, $a['total']);
        $this->assertSame('Roll Agotado', $a['productos'][0]['nombre']);

        [$m] = $this->llamar('menu_consulta');
        $this->assertSame('Roll Disponible', $m['menu']['Rolls'][0]['nombre']);
        $this->assertCount(1, $m['menu']['Rolls']);
    }

    public function test_cliente_buscar_enmascara_y_no_filtra_datos_sensibles(): void
    {
        $this->usuario('cliente', ['name' => 'Laura Gomez', 'email' => 'laura.gomez@ejemplo.com', 'phone' => '2821234567', 'rfc' => 'GOLA800101ABC', 'points' => 120]);

        [$d, , $texto] = $this->llamar('cliente_buscar', ['texto' => 'Laura']);

        $this->assertSame(1, $d['total']);
        $this->assertSame('la***@ejemplo.com', $d['clientes'][0]['correo']);
        $this->assertSame(120, $d['clientes'][0]['puntos']);
        foreach (['2821234567', 'GOLA800101ABC', 'laura.gomez@ejemplo.com', 'password'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $texto);
        }
    }

    public function test_configuracion_publica_no_expone_datos_bancarios(): void
    {
        Setting::setGroup('pedidos', ['banco_clabe' => '012345678901234567', 'whatsapp_pedidos' => '522828253243']);

        [, , $texto] = $this->llamar('configuracion_publica');

        $this->assertStringNotContainsString('012345678901234567', $texto);
        $this->assertStringNotContainsString('522828253243', $texto);
        $this->assertStringContainsString('zonas_envio', $texto);
    }

    public function test_facturas_no_exponen_datos_fiscales(): void
    {
        $cliente = $this->usuario('cliente');
        $pedido = Pedido::create([
            'folio' => 'POP-F'.strtoupper(Str::random(5)), 'tracking_token' => Str::random(64), 'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'X', 'metodo_pago' => 'efectivo', 'estado_pago' => 'pagado', 'estado' => 'entregado',
            'subtotal' => 100, 'total' => 100,
        ]);
        $f = Factura::create([
            'user_id' => $cliente->id, 'pedido_id' => $pedido->id, 'ticket_path' => 'secreto/ticket.jpg', 'rfc' => 'XAXX010101000',
            'razon_social' => 'Empresa Secreta SA', 'regimen_fiscal' => '601', 'codigo_postal' => '91270', 'uso_cfdi' => 'G03',
            'email' => 'fiscal@ejemplo.com', 'estado' => 'en_proceso',
        ]);
        $f->forceFill(['updated_at' => now()->subDays(10)])->saveQuietly();

        [$p] = $this->llamar('facturas_por_estado');
        $this->assertSame(1, $p['por_estado']['en_proceso']);

        [$a, , $texto] = $this->llamar('facturas_atoradas');
        $this->assertSame(1, $a['total']);
        foreach (['XAXX010101000', 'Empresa Secreta', 'fiscal@ejemplo.com', 'secreto/ticket.jpg'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $texto);
        }
    }

    public function test_resumen_diario_se_envia_y_respeta_destino_y_dia_cerrado(): void
    {
        Mail::fake();
        Setting::setGroup('pedidos', ['horarios' => json_encode(array_map(
            fn ($d) => ['day_of_week' => $d, 'nombre' => 'D'.$d, 'abierto' => true, 'apertura' => '14:00', 'cierre' => '21:30'],
            range(0, 6)
        ))]);

        config(['resumen.email' => '']);
        $this->artisan('resumen:diario')->assertSuccessful();
        Mail::assertNothingSent();

        config(['resumen.email' => 'emmanuel@ejemplo.com']);
        $this->artisan('resumen:diario')->assertSuccessful();
        Mail::assertSent(ResumenDiarioMail::class, fn ($m) => $m->hasTo('emmanuel@ejemplo.com'));

        Mail::fake();
        Setting::setGroup('pedidos', ['horarios' => json_encode(array_map(
            fn ($d) => ['day_of_week' => $d, 'nombre' => 'D'.$d, 'abierto' => false, 'apertura' => '14:00', 'cierre' => '21:30'],
            range(0, 6)
        ))]);
        $this->artisan('resumen:diario')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('resumen:diario --forzar')->assertSuccessful();
        Mail::assertSent(ResumenDiarioMail::class);
    }

    public function test_el_correo_se_renderiza_con_los_datos_del_dia(): void
    {
        $datos = app(\App\Services\Consulta\ResumenDiaConsulta::class)->dia();
        $html = (new ResumenDiarioMail($datos))->render();

        $this->assertStringContainsString('Cierre del día', $html);
        $this->assertStringContainsString($datos['fecha'], $html);
    }
}

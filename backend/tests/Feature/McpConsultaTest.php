<?php

namespace Tests\Feature;

use App\Models\DrinkType;
use App\Models\Mesero;
use App\Models\MeseroPointsLog;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class McpConsultaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario('admin');
    }

    private function usuario(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.Str::random(8).'@mcp.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function tokenMcp(User $u): string
    {
        return $u->createToken('mcp-consulta', ['mcp:read'])->plainTextToken;
    }

    private function rpc(string $token, string $method, array $params = [], int $id = 1)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);
    }

    private function llamar(string $token, string $tool, array $args = [])
    {
        $r = $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk();

        return [json_decode($r->json('result.content.0.text'), true), $r->json('result.isError')];
    }

    public function test_sin_token_es_401_y_otros_roles_403(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();

        foreach (['mesero', 'oficina', 'cliente'] as $rol) {
            $this->rpc($this->tokenMcp($this->usuario($rol)), 'ping')->assertForbidden();
        }
    }

    public function test_token_revocado_falla(): void
    {
        $token = $this->tokenMcp($this->admin);
        $this->rpc($token, 'ping')->assertOk();

        $this->admin->tokens()->delete();
        $this->app['auth']->forgetGuards();

        $this->rpc($token, 'ping')->assertUnauthorized();
    }

    public function test_el_token_mcp_no_entra_a_ninguna_otra_ruta(): void
    {
        // Sin limitador: cientos de peticiones darían 429 y ocultarían el resultado real de cada ruta.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $token = $this->tokenMcp($this->admin);
        $permitidas = ['api/mcp', 'api/auth/logout'];

        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (! str_starts_with($uri, 'api/') || in_array($uri, $permitidas, true)) {
                continue;
            }
            $uri = preg_replace('/\{[^}]+\}/', '1', $uri);

            foreach (array_diff($ruta->methods(), ['HEAD', 'OPTIONS']) as $metodo) {
                $resp = $this->withHeader('Authorization', 'Bearer '.$token)->json($metodo, '/'.$uri);
                // Las rutas públicas (sin auth) no se evalúan; las autenticadas deben rechazarlo.
                // 404 = el binding de modelo falla antes del controlador (id 1 no existe): tampoco se ejecuta nada.
                $middleware = $ruta->gatherMiddleware();
                $protegida = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth:sanctum'));
                if ($protegida) {
                    $this->assertContains(
                        $resp->getStatusCode(),
                        [401, 403, 404, 423],
                        "El token mcp:read no debe abrir {$metodo} /{$uri} (dio {$resp->getStatusCode()})"
                    );
                }
            }
        }
    }

    public function test_initialize_y_lista_de_herramientas_solo_lectura(): void
    {
        $token = $this->tokenMcp($this->admin);

        $this->rpc($token, 'initialize')->assertOk()->assertJsonPath('result.serverInfo.name', 'pop-perote-consulta');

        $tools = $this->rpc($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertNotEmpty($tools);
        foreach ($tools as $t) {
            $this->assertTrue($t['annotations']['readOnlyHint']);
            $this->assertFalse($t['annotations']['destructiveHint']);
        }
        $nombres = array_column($tools, 'name');
        foreach (['resumen_hoy', 'ventas_resumen', 'bebidas_puntuables', 'tickets_por_mesero'] as $n) {
            $this->assertContains($n, $nombres);
        }
    }

    public function test_metodo_desconocido_y_notificacion(): void
    {
        $token = $this->tokenMcp($this->admin);

        $this->rpc($token, 'resources/read')->assertOk()->assertJsonPath('error.code', -32601);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertStatus(202);
    }

    public function test_ventas_resumen_coincide_con_pagos_sembrados(): void
    {
        $token = $this->tokenMcp($this->admin);
        $pedido = Pedido::create([
            'folio' => 'POP-M'.strtoupper(Str::random(5)),
            'tracking_token' => Str::random(64),
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Cliente',
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pagado',
            'estado' => 'entregado',
            'subtotal' => 300,
            'total' => 300,
            'canal_origen' => 'mostrador',
        ]);
        Pago::create(['pedido_id' => $pedido->id, 'metodo' => 'efectivo', 'monto' => 300, 'registrado_por' => $this->admin->id, 'idempotency_key' => (string) Str::uuid()]);

        [$datos, $err] = $this->llamar($token, 'ventas_resumen');

        $this->assertFalse($err);
        $this->assertEquals(300.0, $datos['ventas_cobradas']);
        $this->assertSame(1, $datos['pedidos_cobrados']);

        [$cmp] = $this->llamar($token, 'ventas_comparativo');
        $this->assertEquals(300.0, $cmp['actual']['ventas_cobradas']);
        $this->assertEquals(0.0, $cmp['anterior']['ventas_cobradas']);
    }

    public function test_bebidas_y_tickets_por_mesero(): void
    {
        $token = $this->tokenMcp($this->admin);
        DrinkType::create(['slug' => 'cocktail', 'label' => 'Cóctel', 'points' => 10, 'active' => true, 'sort_order' => 1]);
        $ana = Mesero::create(['user_id' => $this->usuario('mesero')->id, 'nombre' => 'Ana', 'activo' => true]);
        Mesero::create(['user_id' => $this->usuario('mesero')->id, 'nombre' => 'Beto', 'activo' => true]);

        MeseroPointsLog::create([
            'mesero_id' => $ana->id, 'category' => 'cocktail', 'quantity' => 3, 'points' => 30,
            'multiplier' => 1.0, 'status' => 'approved', 'origen' => 'manual',
        ]);

        [$b] = $this->llamar($token, 'bebidas_puntuables');
        $this->assertSame(3, $b['bebidas_aprobadas']);
        $this->assertSame(30, $b['puntos_otorgados']);
        $this->assertSame('Ana', $b['por_mesero'][0]['mesero']);

        [$t] = $this->llamar($token, 'tickets_por_mesero');
        $this->assertSame('Ana', $t['ya_subieron'][0]['mesero']);
        $this->assertSame(['Beto'], $t['no_han_subido']);
    }

    public function test_parametros_invalidos_devuelven_error_de_herramienta_y_se_audita(): void
    {
        $token = $this->tokenMcp($this->admin);

        [, $err] = $this->llamar($token, 'ventas_resumen', ['desde' => '2026-01-01', 'hasta' => '2026-06-01']);
        $this->assertTrue($err);

        $r = $this->rpc($token, 'tools/call', ['name' => 'no_existe'])->assertOk();
        $this->assertTrue($r->json('result.isError'));

        $this->assertGreaterThan(0, Activity::where('event', 'mcp.consulta')->count());
    }

    public function test_no_existe_ninguna_herramienta_de_escritura(): void
    {
        $tools = $this->rpc($this->tokenMcp($this->admin), 'tools/list')->json('result.tools');

        foreach (array_column($tools, 'name') as $nombre) {
            $this->assertDoesNotMatchRegularExpression('/^(crear|editar|borrar|eliminar|actualizar|aprobar|rechazar|cambiar|ajustar|enviar)/', $nombre);
        }
    }
}

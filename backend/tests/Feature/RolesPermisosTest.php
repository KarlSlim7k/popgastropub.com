<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\MenuCategoria;
use App\Models\Mesero;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditoriaOperativa;
use App\Services\PedidoNotificationService;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class RolesPermisosTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['cliente', 'mesero', 'oficina', 'cocina', 'barra', 'admin'];

    /** Matriz de la sección 2 del plan, escrita aparte de config/permissions.php. */
    private const MATRIZ = [
        'pedidos.ver_tablero' => ['mesero', 'oficina', 'admin'],
        'pedidos.cambiar_estado' => ['mesero', 'oficina', 'admin'],
        'pedidos.capturar' => ['mesero', 'oficina', 'admin'],
        'pedidos.agregar_items' => ['mesero', 'oficina', 'admin'],
        'pedidos.cobrar' => ['oficina', 'admin'],
        'pedidos.validar_spei' => ['mesero', 'oficina', 'admin'],
        'pedidos.asignar_mesero' => ['oficina', 'admin'],
        'pedidos.hoja_sr' => ['oficina', 'admin'],
        'comandas.auto_imprimir' => ['oficina', 'admin'],
        'pedidos.reasignar_mesero_post_cobro' => ['admin'],
        'pedidos.cancelar_cobrado' => ['admin'],
        'pedidos.archivar' => ['admin'],
        'pedidos.eliminar' => ['admin'],
        'kds.cocina' => ['mesero', 'cocina', 'admin'],
        'kds.barra' => ['barra', 'admin'],
        'kds.barra2' => ['barra', 'admin'],
        'menu.toggle_86' => ['mesero', 'cocina', 'barra', 'admin'],
        'ranking.ver' => ['mesero', 'oficina', 'admin'],
        'ranking.dar_puntos' => ['mesero'],
        'estrategico.ver' => ['oficina', 'admin'],
        'facturas.ver' => ['oficina', 'admin'],
        'facturas.marcar_enviada' => ['oficina', 'admin'],
        'recepcion.pausar' => ['mesero', 'oficina', 'admin'],
        'modo_respaldo' => ['oficina', 'admin'],
        'importar.sr' => ['oficina', 'admin'],
        'config.editar' => ['admin'],
        'usuarios.gestionar' => ['admin'],
        'menu.crud' => ['admin'],
        'menu.precios' => ['admin'],
    ];

    private static int $secuencia = 0;

    private function user(string $role, array $extra = []): User
    {
        self::$secuencia++;

        return User::create($extra + [
            'name' => ucfirst($role).' Prueba',
            'email' => $role.self::$secuencia.'@roles.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function pedido(array $extra = []): Pedido
    {
        return Pedido::create($extra + [
            'folio' => 'POP-ROL'.(++self::$secuencia),
            'tracking_token' => 'token-secreto-'.self::$secuencia,
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Invitado',
            'cliente_telefono' => '2821234567',
            'metodo_pago' => 'efectivo',
            'estado' => 'pendiente',
            'subtotal' => 100,
            'total' => 100,
        ]);
    }

    public static function matrizProvider(): iterable
    {
        foreach (self::MATRIZ as $permiso => $permitidos) {
            foreach (self::ROLES as $role) {
                yield "$role $permiso" => [$role, $permiso, in_array($role, $permitidos, true)];
            }
        }
    }

    #[DataProvider('matrizProvider')]
    public function test_matriz_rol_permiso(string $role, string $permiso, bool $esperado): void
    {
        $user = new User(['role' => $role]);

        $this->assertSame($esperado, $user->hasPermission($permiso));
    }

    public function test_config_no_tiene_roles_ni_permisos_fuera_de_la_matriz(): void
    {
        $this->assertSame(self::ROLES, Permissions::roles());

        $declarados = collect(config('permissions.roles'))->flatten()->unique()->sort()->values()->all();
        $this->assertSame(collect(self::MATRIZ)->keys()->sort()->values()->all(), $declarados);

        $this->assertSame([], config('permissions.roles')['rol-inexistente'] ?? []);
        $this->assertFalse((new User(['role' => 'rol-inexistente']))->hasPermission('pedidos.ver_tablero'));
    }

    public function test_middleware_permission(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'permission:pedidos.cobrar,kds.cocina'])
            ->get('/api/_test/permiso', fn () => response()->json(['ok' => true]));

        $this->getJson('/api/_test/permiso')->assertUnauthorized();

        foreach (self::ROLES as $role) {
            $esperado = in_array($role, ['mesero', 'oficina', 'cocina', 'admin'], true) ? 200 : 403;
            $this->actingAs($this->user($role), 'sanctum')
                ->getJson('/api/_test/permiso')
                ->assertStatus($esperado);
        }
    }

    public static function rolProvider(): iterable
    {
        foreach (self::ROLES as $role) {
            yield $role => [$role];
        }
    }

    /**
     * Las rutas de staff, ranking y admin conservan el acceso previo a F1,
     * salvo pedidos (F2), que se rigen por permiso e incluyen a oficina.
     */
    #[DataProvider('rolProvider')]
    public function test_matriz_rol_endpoint_staff_y_admin(string $role): void
    {
        Http::fake();
        Mail::fake();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);

        $user = $this->user($role);
        if ($role === 'mesero') {
            Mesero::create(['user_id' => $user->id, 'nombre' => $user->name]);
        }
        $this->actingAs($user, 'sanctum');

        $revisadas = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            $permitidos = match (true) {
                str_starts_with($uri, 'api/admin/') => ['admin'],
                $uri === 'api/ranking/points' => ['mesero'],
                // F7: comandas por estación; hoja SR e impresión automática solo oficina.
                str_contains($uri, '/comanda/') => ['mesero', 'oficina', 'cocina', 'barra', 'admin'],
                str_ends_with($uri, '/hoja-sr'), $uri === 'api/staff/comandas/auto' => ['oficina', 'admin'],
                // Captura rápida y estado en vivo: permisos pedidos.capturar / cambiar_estado (los tres roles de pedidos).
                str_starts_with($uri, 'api/staff/captura/') => ['mesero', 'oficina', 'admin'],
                str_starts_with($uri, 'api/staff/pedidos'), $uri === 'api/staff/catalogo-interno' => ['mesero', 'oficina', 'admin'],
                str_starts_with($uri, 'api/staff/'), str_starts_with($uri, 'api/ranking') => ['mesero', 'admin'],
                default => null,
            };

            if ($permitidos === null) {
                continue;
            }

            $metodo = $route->methods()[0];
            $url = '/'.preg_replace('/\{[^}]+\}/', '999999', $uri);
            $status = $this->json($metodo, $url)->baseResponse->getStatusCode();
            $revisadas++;

            if (in_array($role, $permitidos, true)) {
                $this->assertNotContains($status, [401, 403], "$role debe entrar a $metodo $uri");
            } else {
                // Con binding de modelo, Laravel responde 404 antes de evaluar el rol.
                $conBinding = $route->signatureParameters(['subClass' => Model::class]) !== [];
                $this->assertContains($status, $conBinding ? [403, 404] : [403], "$role no debe entrar a $metodo $uri");
            }
        }

        $this->assertGreaterThan(80, $revisadas);
    }

    public function test_invitado_no_entra_a_staff_ni_admin(): void
    {
        $this->getJson('/api/staff/pedidos')->assertUnauthorized();
        $this->getJson('/api/admin/usuarios')->assertUnauthorized();
    }

    #[DataProvider('rolProvider')]
    public function test_matriz_rol_seguimiento(string $role): void
    {
        $pedido = $this->pedido();
        $puede = in_array($role, ['mesero', 'oficina', 'admin'], true);

        $response = $this->actingAs($this->user($role), 'sanctum')
            ->getJson("/api/pedidos/seguimiento/{$pedido->folio}");

        $response->assertStatus($puede ? 200 : 403);

        // El enlace de reclamo (con el token) solo lo recibe quien ve el tablero.
        if ($puede) {
            $this->assertStringContainsString($pedido->tracking_token, $response->json('pedido.reclamo.url'));
        }
    }

    public function test_seguimiento_con_token_o_pedido_propio_sigue_igual(): void
    {
        $this->getJson('/api/pedidos/seguimiento/'.$this->pedido()->folio)->assertForbidden();
        $conToken = $this->pedido();
        $this->getJson("/api/pedidos/seguimiento/{$conToken->folio}?token={$conToken->tracking_token}")->assertOk();

        $dueno = $this->user('cliente');
        $propio = $this->pedido(['user_id' => $dueno->id]);
        $this->actingAs($dueno, 'sanctum')->getJson("/api/pedidos/seguimiento/{$propio->folio}")->assertOk();
    }

    public function test_push_de_pedido_nuevo_solo_a_quien_ve_el_tablero(): void
    {
        Queue::fake();

        foreach (self::ROLES as $role) {
            PushSubscription::create([
                'user_id' => $this->user($role)->id,
                'endpoint' => "https://push.test/$role",
                'p256dh' => 'p',
                'auth' => 'a',
            ]);
        }

        PedidoNotificationService::notifyNewOrder($this->pedido());

        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) {
            $endpoints = collect($job->subscriptions)->pluck('endpoint')->sort()->values()->all();

            return $endpoints === ['https://push.test/admin', 'https://push.test/mesero', 'https://push.test/oficina'];
        });
    }

    public function test_backfill_crea_filas_de_meseros_y_es_idempotente(): void
    {
        $sinFila = $this->user('mesero', ['name' => 'Ana Lucía Pérez']);
        $inactivo = $this->user('mesero', ['status' => 'inactivo']);
        $conFila = $this->user('mesero');
        Mesero::create(['user_id' => $conFila->id, 'nombre' => 'Original', 'puntos' => 77]);
        $oficina = $this->user('oficina');
        $borrado = $this->user('mesero');
        $borrado->delete();

        $migracion = require database_path('migrations/2026_12_05_000001_backfill_meseros_profiles.php');
        $migracion->up();
        $migracion->up();

        $this->assertSame(1, Mesero::where('user_id', $sinFila->id)->count());
        $this->assertDatabaseHas('meseros', [
            'user_id' => $sinFila->id, 'nombre' => 'Ana Lucía Pérez', 'iniciales' => 'AL', 'activo' => true, 'puntos' => 0,
        ]);
        $this->assertDatabaseHas('meseros', ['user_id' => $inactivo->id, 'activo' => false, 'status' => 'inactivo']);
        $this->assertSame(1, Mesero::where('user_id', $conFila->id)->count());
        $this->assertDatabaseHas('meseros', ['user_id' => $conFila->id, 'nombre' => 'Original', 'puntos' => 77]);
        $this->assertSame(0, Mesero::whereIn('user_id', [$oficina->id, $borrado->id])->count());
    }

    public function test_role_middleware_ya_no_crea_filas_de_mesero(): void
    {
        $mesero = $this->user('mesero');

        $this->actingAs($mesero, 'sanctum')->getJson('/api/staff/pedidos')->assertOk();

        $this->assertDatabaseMissing('meseros', ['user_id' => $mesero->id]);
    }

    public function test_usuarios_rechaza_roles_invalidos_y_acepta_los_seis(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum');
        $objetivo = $this->user('cliente');

        $base = ['name' => 'Nuevo', 'password' => 'password123'];

        $this->postJson('/api/admin/usuarios', $base + ['email' => 'x@roles.test', 'role' => 'superadmin'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->putJson("/api/admin/usuarios/{$objetivo->id}", ['role' => 'gerente'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->assertSame('cliente', $objetivo->fresh()->role);

        foreach (self::ROLES as $role) {
            $this->postJson('/api/admin/usuarios', $base + ['email' => "nuevo-$role@roles.test", 'role' => $role])
                ->assertCreated()->assertJsonPath('role', $role);
        }
    }

    public function test_asignar_rol_mesero_crea_el_perfil(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum');

        $id = $this->postJson('/api/admin/usuarios', [
            'name' => 'Luis Mora', 'email' => 'luis@roles.test', 'password' => 'password123', 'role' => 'mesero',
        ])->assertCreated()->json('id');

        $this->assertDatabaseHas('meseros', ['user_id' => $id, 'iniciales' => 'LM', 'activo' => true]);

        $cliente = $this->user('cliente');
        $this->putJson("/api/admin/usuarios/{$cliente->id}", ['role' => 'mesero'])->assertOk();
        $this->assertDatabaseHas('meseros', ['user_id' => $cliente->id, 'activo' => true]);

        $userId = $this->postJson('/api/admin/meseros', [
            'name' => 'Eva Ríos', 'status' => 'descanso', 'accountEmail' => 'eva@roles.test', 'password' => 'password123',
            'cocktailPoints' => 5,
        ])->assertCreated()->json('userId');

        $this->assertDatabaseHas('meseros', [
            'user_id' => $userId, 'status' => 'descanso', 'activo' => false, 'puntos' => 5, 'cocktail_points' => 5,
        ]);
    }

    public function test_cambiar_rol_o_desactivar_revoca_tokens(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum');
        $user = $this->user('cocina');
        $user->createToken('tablet');

        $this->putJson("/api/admin/usuarios/{$user->id}", ['name' => 'Otro nombre', 'role' => 'cocina'])->assertOk();
        $this->assertSame(1, $user->tokens()->count());

        $this->putJson("/api/admin/usuarios/{$user->id}", ['role' => 'barra'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());

        $user->createToken('tablet');
        $this->putJson("/api/admin/usuarios/{$user->id}", ['status' => 'inactivo'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_no_se_elimina_el_ultimo_admin(): void
    {
        $admin = $this->user('admin');
        $otro = $this->user('oficina');

        // Oficina no gestiona usuarios; el único admin no puede eliminarse.
        $this->actingAs($otro, 'sanctum')->deleteJson("/api/admin/usuarios/{$admin->id}")->assertForbidden();
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/usuarios/{$admin->id}")->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'deleted_at' => null]);
    }

    public function test_role_y_user_id_del_body_se_ignoran(): void
    {
        $admin = $this->user('admin');

        $this->postJson('/api/auth/register', [
            'name' => 'Intruso', 'email' => 'intruso@roles.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'terms_accepted' => true,
            'role' => 'admin', 'user_id' => $admin->id,
        ])->assertSuccessful();
        $intruso = User::where('email', 'intruso@roles.test')->firstOrFail();
        $this->assertSame('cliente', $intruso->role);

        $this->actingAs($intruso, 'sanctum')
            ->putJson('/api/auth/profile', ['name' => 'Cambiado', 'role' => 'admin', 'user_id' => $admin->id])
            ->assertOk();
        $this->assertSame('cliente', $intruso->fresh()->role);
        $this->assertSame('Admin Prueba', $admin->fresh()->name);

        $this->getJson('/api/staff/pedidos?role=admin&user_id='.$admin->id)->assertForbidden();
    }

    public function test_pedido_ignora_role_y_user_id_del_body(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
        Queue::fake();
        Setting::setGroup('pedidos', ['recepcion_activa' => 'true']);

        $producto = Producto::create([
            'nombre' => 'Snack', 'categoria' => 'Snacks', 'precio' => 75,
            'disponible' => true, 'orden_en_linea' => true,
        ]);
        $victima = $this->user('cliente');

        $folio = $this->postJson('/api/pedidos', [
            'tipo_entrega' => 'recoger',
            'cliente_nombre' => 'Invitado',
            'cliente_telefono' => '2821111111',
            'metodo_pago' => 'efectivo',
            'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
            'user_id' => $victima->id,
            'role' => 'admin',
        ])->assertCreated()->json('pedido.folio');

        $this->assertNull(Pedido::where('folio', $folio)->firstOrFail()->user_id);

        Carbon::setTestNow();
    }

    public function test_es_bebida_bar_stars_lee_la_tabla_con_respaldo(): void
    {
        $categoria = MenuCategoria::firstOrCreate(
            ['nombre' => 'Refrescos prueba'],
            ['slug' => 'refrescos-prueba', 'es_bebida_bar_stars' => true]
        );
        $this->assertTrue(Producto::esBebidaBarStars('Refrescos prueba'));

        // Guardar la categoría invalida la caché.
        $categoria->update(['es_bebida_bar_stars' => false]);
        $this->assertFalse(Producto::esBebidaBarStars('Refrescos prueba'));

        // La tabla manda sobre la constante.
        MenuCategoria::where('nombre', 'MIXOLOGIA')->firstOrFail()->update(['es_bebida_bar_stars' => false]);
        $this->assertFalse(Producto::esBebidaBarStars('MIXOLOGIA'));

        // Sin fila en la tabla: respaldo en BEVERAGE_CATEGORIES.
        $this->assertTrue(Producto::esBebidaBarStars('Bebidas'));
        $this->assertFalse(Producto::esBebidaBarStars('Categoria desconocida'));
    }

    public function test_auditoria_operativa_usa_activity_log(): void
    {
        $user = $this->user('oficina');
        $pedido = $this->pedido();

        AuditoriaOperativa::log('pedido.prueba', $pedido, ['estado' => 'pendiente'], ['estado' => 'confirmado'], $user);

        $registro = Activity::where('log_name', 'operativa')->sole();
        $this->assertSame('pedido.prueba', $registro->event);
        $this->assertSame($user->id, (int) $registro->causer_id);
        $this->assertSame($pedido->id, (int) $registro->subject_id);
        $this->assertSame('confirmado', $registro->properties['despues']['estado']);
        $this->assertArrayHasKey('ip', $registro->properties->all());
    }
}

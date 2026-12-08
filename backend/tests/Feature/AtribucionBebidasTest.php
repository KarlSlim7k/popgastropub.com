<?php

namespace Tests\Feature;

use App\Events\PedidoCobrado;
use App\Models\DrinkType;
use App\Models\MenuCategoria;
use App\Models\Mesa;
use App\Models\Mesero;
use App\Models\MeseroPointsLog;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\Setting;
use App\Models\User;
use App\Services\MeseroSaleApprovalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AtribucionBebidasTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private Mesero $ana;

    private Mesero $beto;

    private Producto $mezcal;

    private Producto $roll;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setGroup('pedidos', ['atribucion_bebidas' => 'true', 'cobro_oficina' => 'true', 'recepcion_activa' => 'true']);

        MenuCategoria::updateOrCreate(['slug' => 'sushi'], ['nombre' => 'Sushi', 'orden' => 1, 'activa' => true, 'estacion' => 'cocina']);
        MenuCategoria::updateOrCreate(['slug' => 'bebidas'], ['nombre' => 'Bebidas', 'orden' => 2, 'activa' => true, 'estacion' => 'barra', 'es_bebida_bar_stars' => true]);

        DrinkType::create(['slug' => 'mezcal', 'label' => 'Mezcal', 'points' => 30, 'icon' => 'local_bar', 'active' => true]);

        $this->ana = $this->mesero('Ana', 1.5);
        $this->beto = $this->mesero('Beto', 1.0);

        $this->mezcal = Producto::create(['nombre' => 'Mezcal Copa', 'categoria' => 'Bebidas', 'precio' => 90, 'bar_type' => 'mezcal', 'disponible' => true, 'orden_en_linea' => false]);
        $this->roll = Producto::create(['nombre' => 'Roll', 'categoria' => 'Sushi', 'precio' => 100, 'disponible' => true, 'orden_en_linea' => true]);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.Str::random(8).'@f6.test',
            'password' => bcrypt('password123'),
            'role' => $role,
        ]);
    }

    private function mesero(string $nombre, float $mult): Mesero
    {
        return Mesero::create([
            'user_id' => $this->user('mesero')->id,
            'nombre' => $nombre,
            'iniciales' => strtoupper(substr($nombre, 0, 2)),
            'activo' => true,
            'point_multiplier' => $mult,
        ]);
    }

    private function pedido(array $extra = []): Pedido
    {
        return Pedido::create($extra + [
            'folio' => 'POP-F6'.(++$this->seq).strtoupper(Str::random(4)),
            'tracking_token' => Str::random(64),
            'tipo_entrega' => 'mesa',
            'cliente_nombre' => 'Mesa 1',
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
            'estado' => 'listo',
            'subtotal' => 100,
            'total' => 100,
        ]);
    }

    private function item(Pedido $pedido, Producto $producto, int $cantidad = 1, ?int $meseroId = null): PedidoItem
    {
        return PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => $producto->id,
            'nombre_snapshot' => $producto->nombre,
            'categoria_snapshot' => $producto->categoria,
            'cantidad' => $cantidad,
            'precio_base' => $producto->precio,
            'precio_opciones' => 0,
            'precio_unitario' => $producto->precio,
            'subtotal' => $producto->precio * $cantidad,
            'estacion' => $producto->bar_type ? 'barra' : 'cocina',
            'estado' => 'pendiente',
            'mesero_id' => $meseroId,
        ]);
    }

    private function cobrar(Pedido $pedido): void
    {
        event(new PedidoCobrado($pedido->fresh()));
    }

    public function test_solo_cuentan_bebidas_con_bar_type_y_mesero(): void
    {
        $pedido = $this->pedido(['mesero_id' => $this->ana->id]);
        $this->item($pedido, $this->mezcal, 2, $this->ana->id);
        $this->item($pedido, $this->roll, 3, $this->ana->id);
        // Bebida en categoría de bebidas pero sin bar_type (p. ej. agua).
        $agua = Producto::create(['nombre' => 'Agua', 'categoria' => 'Bebidas', 'precio' => 20, 'disponible' => true]);
        $this->item($pedido, $agua, 1, $this->ana->id);

        $this->cobrar($pedido);

        $this->assertSame(1, MeseroPointsLog::count());
        $log = MeseroPointsLog::first();
        $this->assertSame('pedido', $log->origen);
        $this->assertSame('mezcal', $log->category);
        $this->assertSame(2, $log->quantity);
        $this->assertSame(90, $log->points); // 30 × 2 × 1.5
    }

    public function test_comida_da_cero_logs(): void
    {
        $pedido = $this->pedido(['mesero_id' => $this->ana->id]);
        $this->item($pedido, $this->roll, 2, $this->ana->id);

        $this->cobrar($pedido);

        $this->assertSame(0, MeseroPointsLog::count());
    }

    public function test_item_sin_mesero_da_cero_y_hereda_el_del_pedido_si_falta_el_del_item(): void
    {
        $sinMesero = $this->pedido();
        $this->item($sinMesero, $this->mezcal);
        $this->cobrar($sinMesero);
        $this->assertSame(0, MeseroPointsLog::count());

        $conPedido = $this->pedido(['mesero_id' => $this->beto->id]);
        $item = $this->item($conPedido, $this->mezcal);
        $this->cobrar($conPedido);

        $this->assertSame(1, MeseroPointsLog::count());
        $this->assertSame($this->beto->id, MeseroPointsLog::first()->mesero_id);
        $this->assertSame($item->id, MeseroPointsLog::first()->pedido_item_id);
    }

    public function test_logs_nacen_pending_y_al_aprobar_suman_puntos(): void
    {
        $pedido = $this->pedido();
        $this->item($pedido, $this->mezcal, 1, $this->ana->id);
        $this->cobrar($pedido);

        $log = MeseroPointsLog::firstOrFail();
        $this->assertSame('pending', $log->status);
        $this->assertSame(0, (int) $this->ana->fresh()->puntos);

        app(MeseroSaleApprovalService::class)->approve($log, $this->user('admin'));

        $this->assertSame('approved', $log->fresh()->status);
        $this->assertSame(45, (int) $this->ana->fresh()->puntos); // 30 × 1 × 1.5
    }

    public function test_segundo_pedido_cobrado_no_duplica(): void
    {
        $pedido = $this->pedido();
        $this->item($pedido, $this->mezcal, 1, $this->ana->id);

        $this->cobrar($pedido);
        $this->cobrar($pedido); // pago anulado y vuelto a cobrar

        $this->assertSame(1, MeseroPointsLog::count());
    }

    public function test_cobro_real_dispara_la_atribucion(): void
    {
        $pedido = $this->pedido(['total' => 90, 'subtotal' => 90]);
        $this->item($pedido, $this->mezcal, 1, $this->ana->id);

        $this->actingAs($this->user('oficina'), 'sanctum')
            ->postJson("/api/oficina/pedidos/{$pedido->id}/pagos", [
                'metodo' => 'terminal',
                'monto' => 90,
                'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated();

        $this->assertSame(1, MeseroPointsLog::where('origen', 'pedido')->count());
    }

    public function test_bandera_apagada_no_crea_logs(): void
    {
        Setting::setGroup('pedidos', ['atribucion_bebidas' => 'false']);
        $pedido = $this->pedido();
        $this->item($pedido, $this->mezcal, 1, $this->ana->id);

        $this->cobrar($pedido);

        $this->assertSame(0, MeseroPointsLog::count());
    }

    public function test_reasignar_con_log_pendiente_lo_actualiza(): void
    {
        $pedido = $this->pedido();
        $item = $this->item($pedido, $this->mezcal, 2, $this->ana->id);
        $this->cobrar($pedido);

        $this->actingAs($this->user('admin'), 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/items/{$item->id}/mesero", ['mesero_id' => $this->beto->id])
            ->assertOk()
            ->assertJsonPath('logs_actualizados', 1)
            ->assertJsonPath('logs_aprobados_sin_cambio', 0);

        $log = MeseroPointsLog::firstOrFail();
        $this->assertSame($this->beto->id, $log->mesero_id);
        $this->assertSame(60, $log->points); // 30 × 2 × 1.0
        $this->assertSame($this->beto->id, $item->fresh()->mesero_id);
    }

    public function test_reasignar_con_log_aprobado_no_lo_toca_y_lo_indica(): void
    {
        $pedido = $this->pedido();
        $item = $this->item($pedido, $this->mezcal, 1, $this->ana->id);
        $this->cobrar($pedido);
        $admin = $this->user('admin');
        app(MeseroSaleApprovalService::class)->approve(MeseroPointsLog::firstOrFail(), $admin);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/mesero", ['mesero_id' => $this->beto->id])
            ->assertOk()
            ->assertJsonPath('logs_actualizados', 0)
            ->assertJsonPath('logs_aprobados_sin_cambio', 1);

        $this->assertSame($this->ana->id, MeseroPointsLog::firstOrFail()->mesero_id);
        $this->assertSame($this->beto->id, $item->fresh()->mesero_id);
        $this->assertSame($this->beto->id, $pedido->fresh()->mesero_id);
    }

    public function test_oficina_asigna_antes_del_cobro_pero_no_reasigna_despues(): void
    {
        $pedido = $this->pedido();
        $this->item($pedido, $this->mezcal, 1);
        $oficina = $this->user('oficina');

        $this->actingAs($oficina, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/mesero", ['mesero_id' => $this->ana->id])
            ->assertOk();

        $pedido->forceFill(['cobrado_at' => now()])->save();

        $this->actingAs($oficina, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/mesero", ['mesero_id' => $this->beto->id])
            ->assertForbidden();
    }

    public function test_cancelar_tras_el_cobro_rechaza_pendientes_y_respeta_aprobados(): void
    {
        $pedido = $this->pedido();
        $pendiente = $this->item($pedido, $this->mezcal, 1, $this->ana->id);
        $aprobado = $this->item($pedido, $this->mezcal, 1, $this->beto->id);
        $this->cobrar($pedido);
        $admin = $this->user('admin');
        app(MeseroSaleApprovalService::class)->approve(MeseroPointsLog::where('pedido_item_id', $aprobado->id)->firstOrFail(), $admin);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/staff/pedidos/{$pedido->id}/status", ['estado' => 'cancelado', 'motivo_cancelacion' => 'Error de captura'])
            ->assertOk();

        $this->assertSame('rejected', MeseroPointsLog::where('pedido_item_id', $pendiente->id)->first()->status);
        $this->assertSame('approved', MeseroPointsLog::where('pedido_item_id', $aprobado->id)->first()->status);
    }

    #[DataProvider('rolesSinPermiso')]
    public function test_roles_sin_permiso_reciben_403(string $role): void
    {
        $pedido = $this->pedido();
        $item = $this->item($pedido, $this->mezcal);
        $user = $this->user($role);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/mesero", ['mesero_id' => $this->ana->id])
            ->assertForbidden();
        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/oficina/pedidos/{$pedido->id}/items/{$item->id}/mesero", ['mesero_id' => $this->ana->id])
            ->assertForbidden();
    }

    public static function rolesSinPermiso(): array
    {
        return [['cocina'], ['barra'], ['cliente'], ['mesero']];
    }

    public function test_capturar_copia_el_mesero_del_pedido_a_sus_items(): void
    {
        $pedido = $this->pedido(['mesero_id' => $this->ana->id]);
        \App\Services\PedidoCreator::guardarItems($pedido, [[
            'producto_id' => $this->mezcal->id,
            'nombre_snapshot' => 'Mezcal Copa',
            'categoria_snapshot' => 'Bebidas',
            'cantidad' => 1,
            'precio_base' => 90,
            'precio_opciones' => 0,
            'precio_unitario' => 90,
            'subtotal' => 90,
        ]]);

        $this->assertSame($this->ana->id, $pedido->itemsRelation()->first()->mesero_id);
    }

    public function test_ranking_manual_sigue_igual(): void
    {
        $user = $this->ana->user;

        $this->actingAs($user)->postJson('/api/ranking/points', ['category' => 'mezcal', 'quantity' => 2])
            ->assertStatus(202);

        $log = MeseroPointsLog::firstOrFail();
        $this->assertSame('manual', $log->origen);
        $this->assertNull($log->pedido_item_id);
        $this->assertSame(90, $log->points); // 30 × 2 × 1.5
        $this->assertSame('pending', $log->status);
    }

    public function test_staff_sales_muestra_origen_y_folio(): void
    {
        $pedido = $this->pedido();
        $this->item($pedido, $this->mezcal, 1, $this->ana->id);
        $this->cobrar($pedido);

        $this->actingAs($this->user('admin'), 'sanctum')
            ->getJson('/api/admin/staff-sales?status=pending')
            ->assertOk()
            ->assertJsonPath('0.origen', 'pedido')
            ->assertJsonPath('0.pedido_folio', $pedido->folio);
    }

    // ---- Tipo Bar Stars por opción (p. ej. clericot en copa o en jarra) ----

    private function clericot(): Producto
    {
        DrinkType::create(['slug' => 'coctel', 'label' => 'Coctel', 'points' => 10, 'icon' => 'local_bar', 'active' => true]);
        DrinkType::create(['slug' => 'pitcher', 'label' => 'Pitcher', 'points' => 25, 'icon' => 'local_bar', 'active' => true]);
        DrinkType::create(['slug' => 'viejo', 'label' => 'Inactivo', 'points' => 99, 'icon' => 'local_bar', 'active' => false]);

        return Producto::create([
            'nombre' => 'Clericot', 'categoria' => 'Bebidas', 'precio' => 65, 'bar_type' => 'coctel',
            'disponible' => true, 'orden_en_linea' => false,
            'grupos_opciones' => [[
                'id' => 'g_tam', 'nombre' => 'Tamaño', 'requerido' => true, 'multiple' => false, 'min_selecciones' => 1, 'max_selecciones' => 1,
                'opciones' => [
                    ['id' => 'o_copa', 'nombre' => 'Copa', 'precio_extra' => 0],
                    ['id' => 'o_jarra', 'nombre' => 'Jarra', 'precio_extra' => 145, 'bar_type' => 'pitcher'],
                    ['id' => 'o_raro', 'nombre' => 'Promo', 'precio_extra' => 0, 'bar_type' => 'viejo'],
                ],
            ], [
                'id' => 'g_extra', 'nombre' => 'Extras', 'requerido' => false, 'multiple' => true, 'min_selecciones' => 0, 'max_selecciones' => 2,
                'opciones' => [
                    ['id' => 'o_fruta', 'nombre' => 'Fruta', 'precio_extra' => 10, 'bar_type' => 'coctel'],
                ],
            ]],
        ]);
    }

    private function conOpciones(PedidoItem $item, array $opciones): PedidoItem
    {
        $item->update(['opciones_seleccionadas' => $opciones]);

        return $item;
    }

    public function test_la_opcion_manda_sobre_el_tipo_del_producto(): void
    {
        $clericot = $this->clericot();
        $pedido = $this->pedido(['mesero_id' => $this->beto->id]);
        $this->conOpciones($this->item($pedido, $clericot, 2, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_jarra', 'bar_type' => 'pitcher']]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_copa']]);

        $this->cobrar($pedido);

        $logs = MeseroPointsLog::orderBy('id')->get(['category', 'points']);
        $this->assertSame([['pitcher', 50], ['coctel', 10]], $logs->map(fn ($l) => [$l->category, $l->points])->all());
    }

    public function test_varias_opciones_con_tipo_gana_la_de_mas_puntos_y_genera_un_solo_log(): void
    {
        $clericot = $this->clericot();
        $pedido = $this->pedido(['mesero_id' => $this->beto->id]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [
            ['grupo_id' => 'g_extra', 'opcion_id' => 'o_fruta', 'bar_type' => 'coctel'],
            ['grupo_id' => 'g_tam', 'opcion_id' => 'o_jarra', 'bar_type' => 'pitcher'],
        ]);

        $this->cobrar($pedido);
        $this->cobrar($pedido);

        $this->assertSame(1, MeseroPointsLog::count());
        $this->assertSame('pitcher', MeseroPointsLog::first()->category);
        $this->assertSame(25, MeseroPointsLog::first()->points);
    }

    public function test_tipo_de_opcion_inactivo_o_inexistente_usa_el_del_producto(): void
    {
        $clericot = $this->clericot();
        $pedido = $this->pedido(['mesero_id' => $this->beto->id]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_raro', 'bar_type' => 'viejo']]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_x', 'bar_type' => 'no-existe']]);

        $this->cobrar($pedido);

        $this->assertSame(['coctel', 'coctel'], MeseroPointsLog::orderBy('id')->pluck('category')->all());
    }

    public function test_producto_sin_tipo_cuenta_si_la_opcion_lo_trae_y_comida_nunca(): void
    {
        $clericot = $this->clericot();
        $clericot->update(['bar_type' => null]);
        $pedido = $this->pedido(['mesero_id' => $this->beto->id]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_copa']]);
        $this->conOpciones($this->item($pedido, $clericot, 1, $this->beto->id), [['grupo_id' => 'g_tam', 'opcion_id' => 'o_jarra', 'bar_type' => 'pitcher']]);
        $this->conOpciones($this->item($pedido, $this->roll, 1, $this->beto->id), [['grupo_id' => 'x', 'opcion_id' => 'y', 'bar_type' => 'pitcher']]);

        $this->cobrar($pedido);

        $this->assertSame(['pitcher'], MeseroPointsLog::pluck('category')->all());
    }

    public function test_la_captura_copia_el_tipo_de_la_opcion_al_pedido(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'America/Mexico_City'));
        Setting::setGroup('pedidos', ['captura_personal' => 'true']);
        $clericot = $this->clericot();

        $resp = $this->actingAs($this->user('oficina'), 'sanctum')->postJson('/api/staff/pedidos', [
            'canal_origen' => 'mesa',
            'tipo_entrega' => 'mesa',
            'mesa_id' => Mesa::firstOrFail()->id,
            'items' => [['producto_id' => $clericot->id, 'cantidad' => 1, 'opciones' => [['grupo_id' => 'g_tam', 'opcion_id' => 'o_jarra']]]],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
        Carbon::setTestNow();

        $item = PedidoItem::where('pedido_id', $resp->json('pedido.id'))->firstOrFail();
        $this->assertSame('pitcher', $item->opciones_seleccionadas[0]['bar_type']);
        $this->assertEquals(210, $item->precio_unitario);
    }

    public function test_admin_conserva_ids_de_opciones_y_descarta_tipos_inexistentes(): void
    {
        $clericot = $this->clericot();
        $grupos = $this->actingAs($this->user('admin'), 'sanctum')->getJson("/api/admin/menu/{$clericot->id}")->assertOk()->json('optionGroups')
            ?? $this->actingAs($this->user('admin'), 'sanctum')->getJson("/api/admin/menu/{$clericot->id}")->json('data.optionGroups');
        $grupos[0]['opciones'][0]['bar_type'] = 'inventado';

        $this->actingAs($this->user('admin'), 'sanctum')->putJson("/api/admin/menu/{$clericot->id}", ['optionGroups' => $grupos])->assertSuccessful();

        $guardado = $clericot->fresh()->grupos_opciones;
        $this->assertSame(['o_copa', 'o_jarra', 'o_raro'], array_column($guardado[0]['opciones'], 'id'));
        $this->assertNull($guardado[0]['opciones'][0]['bar_type']);
        $this->assertSame('pitcher', $guardado[0]['opciones'][1]['bar_type']);
    }
}

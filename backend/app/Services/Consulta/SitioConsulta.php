<?php

namespace App\Services\Consulta;

use App\Models\NewsletterSubscriber;
use App\Models\Producto;
use App\Models\PromoEvent;
use App\Models\PromoLead;
use App\Models\Promocion;
use App\Models\User;
use App\Services\PedidoConfigService;

/**
 * Lo que ve el público (menú, promos, horarios, zonas) y datos de clientes reducidos.
 * Redacción: nunca contraseñas, 2FA, tokens, datos bancarios, teléfonos ni correos completos.
 */
class SitioConsulta
{
    public function menu(?string $categoria = null): array
    {
        $q = Producto::where('disponible', true)->orderBy('categoria')->orderBy('nombre');
        if ($categoria) {
            $q->where('categoria', $categoria);
        }

        $porCategoria = $q->limit(400)->get(['nombre', 'categoria', 'precio', 'precio_promo', 'tiene_promo'])
            ->groupBy('categoria')->map(fn ($g) => $g->map(fn ($p) => [
                'nombre' => $p->nombre,
                'precio' => (float) $p->precio,
                'precio_promo' => $p->tiene_promo ? (float) $p->precio_promo : null,
            ])->values());

        return ['categorias' => $porCategoria->keys()->values(), 'menu' => $porCategoria];
    }

    public function promociones(): array
    {
        $promos = Promocion::where('activa', true)->where('estado', 'activa')->orderBy('titulo')->get();
        $eventos = PromoEvent::whereIn('promocion_id', $promos->pluck('id'))
            ->selectRaw('promocion_id, event_type, count(*) as total')->groupBy('promocion_id', 'event_type')->get()
            ->groupBy('promocion_id');
        $leads = PromoLead::whereIn('promocion_id', $promos->pluck('id'))
            ->selectRaw('promocion_id, count(*) as total')->groupBy('promocion_id')->pluck('total', 'promocion_id');

        return ['total' => $promos->count(), 'promociones' => $promos->map(fn (Promocion $p) => [
            'titulo' => $p->titulo,
            'tipo' => $p->tipo,
            'descuento' => $p->descuento,
            'publicada' => $p->published_at?->toDateString(),
            'vistas' => (int) ($eventos[$p->id]->firstWhere('event_type', 'view')->total ?? 0),
            'clics' => (int) ($eventos[$p->id]->firstWhere('event_type', 'click')->total ?? 0),
            'leads' => (int) ($leads[$p->id] ?? 0),
        ])];
    }

    /** Horarios, zonas y tiempos. NO incluye datos bancarios ni teléfonos. */
    public function configuracionPublica(): array
    {
        $c = PedidoConfigService::getGroup();

        return [
            'horarios' => $c['horarios'],
            'zonas_envio' => collect($c['zonas_envio'])->map(fn ($z) => [
                'nombre' => $z['nombre'] ?? null,
                'minimo_pedido' => (float) ($z['minimo_pedido'] ?? 0),
                'costo_envio' => (float) ($z['costo_envio'] ?? 0),
                'activa' => (bool) ($z['activa'] ?? false),
            ])->values(),
            'tiempo_estimado_domicilio_min' => (int) $c['tiempo_estimado_domicilio_min'],
            'tiempo_estimado_recoger_min' => (int) $c['tiempo_estimado_recoger_min'],
            'foodbooking_visible' => filter_var($c['mostrar_enlace_foodbooking'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function clienteBuscar(string $texto, int $limite = 10): array
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 3) {
            return ['total' => 0, 'clientes' => [], 'aviso' => 'Escribe al menos 3 caracteres.'];
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $texto).'%';
        $lista = User::where('role', 'cliente')
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->limit(max(1, min($limite, 20)))->get();

        return ['total' => $lista->count(), 'clientes' => $lista->map(fn (User $u) => $this->cliente($u))];
    }

    public function clientesTop(int $limite = 10): array
    {
        $lista = User::where('role', 'cliente')->orderByDesc('total_spent')->limit(max(1, min($limite, 30)))->get();

        return ['clientes' => $lista->map(fn (User $u) => $this->cliente($u))];
    }

    /** Clientes con pedidos que llevan N días sin volver. */
    public function clientesInactivos(int $dias = 60, int $limite = 15): array
    {
        $dias = max(7, min($dias, 365));
        $lista = User::where('role', 'cliente')->where('orders_count', '>', 0)
            ->where('last_visit', '<', now()->subDays($dias))
            ->orderByDesc('total_spent')->limit(max(1, min($limite, 30)))->get();

        return ['dias_sin_volver' => $dias, 'clientes' => $lista->map(fn (User $u) => $this->cliente($u))];
    }

    public function newsletterResumen(): array
    {
        return [
            'suscriptores_activos' => NewsletterSubscriber::whereNull('unsubscribed_at')->count(),
            'bajas' => NewsletterSubscriber::whereNotNull('unsubscribed_at')->count(),
            'nuevos_30_dias' => NewsletterSubscriber::whereNull('unsubscribed_at')->where('created_at', '>=', now()->subDays(30))->count(),
        ];
    }

    private function cliente(User $u): array
    {
        return [
            'nombre' => $u->name,
            'correo' => $this->enmascarar((string) $u->email),
            'nivel' => $u->tier,
            'puntos' => (int) $u->points,
            'pedidos' => (int) $u->orders_count,
            'total_gastado' => (float) $u->total_spent,
            'ultima_visita' => $u->last_visit ? \Carbon\Carbon::parse($u->last_visit)->toDateString() : null,
        ];
    }

    private function enmascarar(string $correo): string
    {
        [$u, $d] = array_pad(explode('@', $correo, 2), 2, '');

        return $d === '' ? '***' : mb_substr($u, 0, 2).'***@'.$d;
    }
}

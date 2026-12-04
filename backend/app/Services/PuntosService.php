<?php

namespace App\Services;

use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Pedido;
use App\Models\TicketRedeem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PuntosService
{
    private const DEFAULT_TIER_MULTIPLIERS = [
        'fan' => 1.0,
        'lover' => 1.1,
        'vip' => 1.25,
        'elite' => 1.5,
    ];

    public function __construct(
        private readonly ReferralService $referrals,
        private readonly LoyaltyPointsCalculator $calculator,
    ) {}

    public function asignarPuntosPorCanje(TicketRedeem $ticket, User $cliente): array
    {
        return DB::transaction(function () use ($ticket, $cliente) {
            $ticket = TicketRedeem::where('id', $ticket->id)->lockForUpdate()->first();

            if (! $ticket) {
                throw new \RuntimeException('Ticket no encontrado');
            }

            if ($ticket->canjeado_at) {
                throw new \RuntimeException('Este ticket ya fue canjeado');
            }

            if ($ticket->fecha_expiracion && $ticket->fecha_expiracion->isPast()) {
                throw new \RuntimeException('El ticket ha expirado');
            }

            $calculation = $this->calculator->calculate($ticket, $cliente);
            $puntos = $calculation['total_points'];

            $ticket->update([
                'user_id' => $cliente->id,
                'canjeado_at' => now(),
            ]);

            $cliente->increment('points', $puntos);
            $cliente->refresh();

            LoyaltyTransaction::create([
                'user_id' => $cliente->id,
                'points' => $puntos,
                'concept' => sprintf(
                    'Canje QR ticket #%s (%d base x %s)',
                    $ticket->folio_ticket ?? $ticket->ref,
                    $calculation['base_points'],
                    rtrim(rtrim(number_format($calculation['total_multiplier'], 2, '.', ''), '0'), '.')
                ),
            ]);

            $this->referrals->confirmFirstPurchase($cliente);

            return [
                'puntos_sumar' => $puntos,
                'puntos_base' => $calculation['base_points'],
                'multiplicador' => $calculation['total_multiplier'],
                'nuevo_saldo' => $cliente->points,
                'tier' => $cliente->tier,
                'mesero_asignado' => $ticket->mesero?->nombre,
            ];
        });
    }

    public function asignarPuntosPorPedido(Pedido $pedido): ?array
    {
        return DB::transaction(function () use ($pedido) {
            $pedido = Pedido::where('id', $pedido->id)->lockForUpdate()->first();

            if (! $pedido || ! $pedido->user_id || $pedido->puntos_acreditados_at !== null) {
                return null;
            }

            $cliente = User::where('id', $pedido->user_id)->lockForUpdate()->first();
            if (! $cliente) {
                return null;
            }

            $total = (float) $pedido->total;
            $basePoints = LoyaltyConfig::pointsForAmount($total);
            $tierSlug = LoyaltyTier::resolveSlugForPoints((int) $cliente->points);
            $tier = LoyaltyTier::query()->active()->where('slug', $tierSlug)->first();
            $configuredMultiplier = $tier?->config['points_multiplier'] ?? null;
            $multiplier = is_numeric($configuredMultiplier) && (float) $configuredMultiplier >= 1
                ? (float) $configuredMultiplier
                : (self::DEFAULT_TIER_MULTIPLIERS[$tierSlug] ?? 1.0);

            $puntos = (int) floor($basePoints * $multiplier);

            $pedido->update([
                'puntos_ganados' => $puntos,
                'puntos_acreditados_at' => now(),
            ]);

            if ($puntos > 0) {
                $cliente->increment('points', $puntos);
                LoyaltyTransaction::create([
                    'user_id' => $cliente->id,
                    'points' => $puntos,
                    'concept' => sprintf(
                        'Pedido online #%s (%d base x %s)',
                        $pedido->folio ?? $pedido->id,
                        $basePoints,
                        rtrim(rtrim(number_format($multiplier, 2, '.', ''), '0'), '.')
                    ),
                ]);
            }

            $cliente->increment('orders_count', 1);
            $cliente->increment('total_spent', $total);
            $cliente->update(['last_visit' => now()]);
            $cliente->refresh();

            $this->referrals->confirmFirstPurchase($cliente);

            return [
                'puntos_acreditados' => $puntos,
                'nuevo_saldo' => $cliente->points,
                'tier' => $cliente->tier,
            ];
        });
    }
}

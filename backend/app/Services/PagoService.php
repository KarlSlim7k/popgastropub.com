<?php

namespace App\Services;

use App\Events\PedidoCobrado;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única fuente de verdad del estado "pagado" cuando la bandera cobro_oficina está encendida.
 */
class PagoService
{
    /**
     * @param  array{metodo: string, monto: float|int|string, recibido?: mixed, referencia?: ?string, idempotency_key: string}  $datos
     * @return array{pago: Pago, creado: bool}
     */
    public static function registrar(Pedido|int $pedido, array $datos, User $user): array
    {
        $pedidoId = $pedido instanceof Pedido ? $pedido->id : $pedido;

        try {
            return DB::transaction(fn () => self::registrarBloqueado($pedidoId, $datos, $user));
        } catch (QueryException $e) {
            // Carrera por la misma clave: el otro intento ya la guardó.
            $existente = Pago::where('idempotency_key', $datos['idempotency_key'])->first();
            if ($existente && (int) $existente->pedido_id === $pedidoId) {
                return ['pago' => $existente, 'creado' => false];
            }
            throw $e;
        }
    }

    private static function registrarBloqueado(int $pedidoId, array $datos, User $user): array
    {
        $pedido = Pedido::whereKey($pedidoId)->lockForUpdate()->firstOrFail();

        $existente = Pago::where('idempotency_key', $datos['idempotency_key'])->first();
        if ($existente) {
            if ((int) $existente->pedido_id !== $pedido->id) {
                self::rechazar('idempotency_key', 'Esa clave ya se usó en otro pedido.');
            }

            return ['pago' => $existente, 'creado' => false];
        }

        if ($pedido->estado === 'cancelado') {
            self::rechazar('pedido', 'No se puede cobrar un pedido cancelado.');
        }
        if ($pedido->cobrado_at !== null || $pedido->saldo() <= 0) {
            self::rechazar('pedido', 'Este pedido ya está cobrado.');
        }

        $saldo = $pedido->saldo();
        $monto = round((float) $datos['monto'], 2);
        if ($monto <= 0) {
            self::rechazar('monto', 'El monto debe ser mayor a cero.');
        }
        if ($monto > $saldo) {
            self::rechazar('monto', 'El monto no puede ser mayor al saldo ($' . number_format($saldo, 2) . ').');
        }

        $recibido = null;
        $cambio = null;
        if ($datos['metodo'] === 'efectivo') {
            $recibido = round((float) ($datos['recibido'] ?? 0), 2);
            if ($recibido < $monto) {
                self::rechazar('recibido', 'El efectivo recibido no cubre el monto.');
            }
            // El cambio lo calcula siempre el servidor.
            $cambio = round($recibido - $monto, 2);
        }

        $pago = Pago::create([
            'pedido_id' => $pedido->id,
            'metodo' => $datos['metodo'],
            'monto' => $monto,
            'recibido' => $recibido,
            'cambio' => $cambio,
            'referencia' => $datos['referencia'] ?? null,
            'idempotency_key' => $datos['idempotency_key'],
            'registrado_por_user_id' => $user->id,
        ]);

        $cambios = [];

        // Una transferencia registrada también valida el comprobante SPEI del pedido.
        if ($datos['metodo'] === 'transferencia' && $pedido->metodo_pago === 'transferencia' && $pedido->pago_validado_at === null) {
            $cambios += [
                'pago_validado_at' => now(),
                'pago_validado_por' => $user->id,
                'transferencia_referencia' => $datos['referencia'] ?? $pedido->transferencia_referencia,
            ];
        }

        $cobrado = round($saldo - $monto, 2) <= 0;
        if ($cobrado) {
            $cambios += [
                'estado_pago' => 'pagado',
                'cobrado_at' => now(),
                'cobrado_por_user_id' => $user->id,
            ];
        }

        // Aun sin cambios, se toca el pedido para que el tablero se refresque.
        $cambios ? $pedido->update($cambios) : $pedido->touch();

        PedidoStatusLog::create([
            'pedido_id' => $pedido->id,
            'changed_by' => $user->id,
            'from_status' => $pedido->estado,
            'to_status' => $pedido->estado,
            'comentario' => sprintf(
                'Pago %s de $%s registrado por %s%s',
                $pago->metodo,
                number_format($monto, 2),
                $user->name,
                $cobrado ? ' (pedido cobrado)' : ''
            ),
        ]);

        AuditoriaOperativa::log('pago.registrado', $pago, null, [
            'pedido_id' => $pedido->id,
            'metodo' => $pago->metodo,
            'monto' => $monto,
            'saldo_restante' => round($saldo - $monto, 2),
        ], $user);

        if ($cobrado) {
            $pedidoCobrado = $pedido->fresh();
            DB::afterCommit(fn () => event(new PedidoCobrado($pedidoCobrado)));
        }

        return ['pago' => $pago, 'creado' => true];
    }

    /**
     * Anula un pago (solo admin). Si el pedido estaba cobrado, vuelve a pendiente.
     *
     * Los POP Points ya acreditados NO se revierten: un ajuste, si hace falta, es manual.
     */
    public static function anular(int $pagoId, User $user, ?string $motivo = null): Pago
    {
        return DB::transaction(function () use ($pagoId, $user, $motivo) {
            $pedidoId = Pago::whereKey($pagoId)->firstOrFail()->pedido_id;
            $pedido = Pedido::whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            $pago = Pago::whereKey($pagoId)->lockForUpdate()->firstOrFail();

            if ($pago->anulado_at !== null) {
                self::rechazar('pago', 'Este pago ya está anulado.');
            }

            $pago->update(['anulado_at' => now(), 'anulado_por' => $user->id]);

            $estabaCobrado = $pedido->cobrado_at !== null;
            if ($estabaCobrado) {
                $pedido->update(['estado_pago' => 'pendiente', 'cobrado_at' => null, 'cobrado_por_user_id' => null]);
            } else {
                $pedido->touch();
            }

            PedidoStatusLog::create([
                'pedido_id' => $pedido->id,
                'changed_by' => $user->id,
                'from_status' => $pedido->estado,
                'to_status' => $pedido->estado,
                'comentario' => sprintf('Pago %s de $%s anulado por %s%s', $pago->metodo, number_format((float) $pago->monto, 2), $user->name, $motivo ? ": {$motivo}" : ''),
            ]);

            AuditoriaOperativa::log('pago.anulado', $pago, [
                'pedido_cobrado' => $estabaCobrado,
            ], [
                'pedido_id' => $pedido->id,
                'monto' => (float) $pago->monto,
                'motivo' => $motivo,
            ], $user);

            return $pago;
        });
    }

    private static function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => [$mensaje]]);
    }
}

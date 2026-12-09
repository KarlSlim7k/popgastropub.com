<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Evento;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Centro de eventos: avisos en vivo por rol (sonido, toast y campana en el sitio).
 * Nunca debe romper la operación que lo origina, por eso emitir() traga errores.
 */
class EventoService
{
    public const RETENCION_DIAS = 7;

    /**
     * @param  list<string>  $roles  Roles destinatarios.
     */
    public static function emitir(string $tipo, array $roles, string $titulo, ?string $cuerpo = null, ?string $url = null, array $data = [], ?int $userId = null, bool $push = true): ?Evento
    {
        try {
            if ($roles === [] && $userId === null) {
                return null;
            }

            $evento = Evento::create([
                'tipo' => $tipo,
                'roles' => $roles ?: null,
                'user_id' => $userId,
                'titulo' => $titulo,
                'cuerpo' => $cuerpo,
                'url' => $url,
                'data' => $data ?: null,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            return null;
        }

        if ($push) {
            self::enviarPush($evento);
        }

        return $evento;
    }

    /** Push para quien tiene la app cerrada: mismos destinatarios que el evento. */
    private static function enviarPush(Evento $evento): void
    {
        try {
            $userIds = User::query()
                ->when($evento->user_id, fn ($q) => $q->where('id', $evento->user_id), fn ($q) => $q->whereIn('role', $evento->roles ?? []))
                ->pluck('id');
            if ($userIds->isEmpty()) {
                return;
            }
            $subs = PushSubscription::whereIn('user_id', $userIds)->get(['endpoint', 'p256dh', 'auth'])->toArray();
            if ($subs !== []) {
                SendPushNotification::dispatch($subs, $evento->titulo, (string) $evento->cuerpo, array_merge($evento->data ?? [], [
                    'url' => $evento->url,
                    'tag' => $evento->tipo,
                ]));
            }
        } catch (Throwable) {
            // El push nunca debe romper la operación.
        }
    }

    /**
     * Roles con un permiso. Por defecto excluye admin cuando el permiso es de una estación
     * (admin ve el KDS en solo lectura y no necesita el aviso de cada comanda).
     *
     * @return list<string>
     */
    public static function rolesCon(string $permiso, bool $sinAdmin = false): array
    {
        $roles = Permissions::rolesWith($permiso);

        return array_values($sinAdmin ? array_diff($roles, ['admin']) : $roles);
    }

    /** Eventos nuevos visibles para el usuario (por rol o dirigidos a él). */
    public static function para(User $user, ?int $since, int $limite = 30): Collection
    {
        $query = Evento::query()
            ->where('created_at', '>=', now()->subDays(self::RETENCION_DIAS))
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere(function ($q2) use ($user) {
                        $q2->whereNull('user_id')->where('roles', 'like', '%"' . $user->role . '"%');
                    });
            });

        if ($since !== null) {
            return $query->where('id', '>', $since)->orderBy('id')->limit(100)->get();
        }

        return $query->orderByDesc('id')->limit($limite)->get()->reverse()->values();
    }

    /** Marca (cache) del último evento: permite consultar sin tocar la tabla si nada cambió. */
    public static function ultimoId(): int
    {
        return (int) Evento::max('id');
    }

    public static function purgar(): int
    {
        return Evento::where('created_at', '<', now()->subDays(self::RETENCION_DIAS))->delete();
    }
}

<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Bitácora de acciones operativas sobre la tabla activity_log (log "operativa").
 */
class AuditoriaOperativa
{
    public const LOG = 'operativa';

    public static function log(
        string $accion,
        ?Model $auditable = null,
        ?array $antes = null,
        ?array $despues = null,
        ?User $user = null,
    ): ?Activity {
        $logger = activity(self::LOG)
            ->event($accion)
            ->withProperties([
                'antes' => $antes,
                'despues' => $despues,
                'ip' => request()->ip(),
            ]);

        // Sin $user, el paquete usa el usuario autenticado.
        if ($user) {
            $logger->causedBy($user);
        }

        if ($auditable) {
            $logger->performedOn($auditable);
        }

        return $logger->log($accion);
    }
}

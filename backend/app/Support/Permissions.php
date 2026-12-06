<?php

namespace App\Support;

use App\Models\User;

class Permissions
{
    /** @return list<string> */
    public static function roles(): array
    {
        return array_keys(config('permissions.roles', []));
    }

    public static function allows(User $user, string $permission): bool
    {
        return in_array($permission, config('permissions.roles', [])[$user->role] ?? [], true);
    }

    /** @return list<string> Roles que tienen el permiso. */
    public static function rolesWith(string $permission): array
    {
        return array_keys(array_filter(
            config('permissions.roles', []),
            fn (array $permissions) => in_array($permission, $permissions, true)
        ));
    }
}

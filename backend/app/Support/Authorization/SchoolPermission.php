<?php

namespace App\Support\Authorization;

use Illuminate\Support\Facades\DB;

final class SchoolPermission
{
    /**
     * Resolve defaults with tenant-specific role overrides.
     *
     * An override replaces the configured default for that role and permission.
     * Grants from another active role remain additive.
     *
     * @param array<int, string> $roles
     */
    public static function allowsInTenant(array $roles, string $permission): bool
    {
        if (! in_array($permission, config('school_permissions.catalog', []), true)) {
            return false;
        }

        if ($roles === []) {
            return false;
        }

        $connection = DB::connection('tenant');

        // During clean-install migrations the tenant override table may not exist yet.
        // No override table means the configured role defaults remain authoritative.
        if (! $connection->getSchemaBuilder()->hasTable('role_permission_overrides')) {
            return self::allows($roles, $permission);
        }

        $overrides = $connection
            ->table('role_permission_overrides')
            ->whereIn('role_key', array_unique($roles))
            ->where('permission_key', $permission)
            ->pluck('is_granted', 'role_key')
            ->all();

        return self::allowsWithOverrides($roles, $permission, $overrides);
    }

    /**
     * @param array<int, string> $roles
     * @param array<string, bool|int|string> $overrides Role key to explicit grant/deny.
     */
    public static function allowsWithOverrides(array $roles, string $permission, array $overrides): bool
    {
        if (! in_array($permission, config('school_permissions.catalog', []), true)) {
            return false;
        }

        $defaults = config('school_permissions.roles', []);

        foreach (array_unique($roles) as $role) {
            if (! array_key_exists($role, $defaults)) {
                continue;
            }

            if (array_key_exists($role, $overrides)) {
                if (filter_var($overrides[$role], FILTER_VALIDATE_BOOLEAN)) {
                    return true;
                }

                continue;
            }

            $granted = $defaults[$role];

            if (in_array('*', $granted, true) || in_array($permission, $granted, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, string> $roles
     */
    public static function allows(array $roles, string $permission): bool
    {
        if (! in_array($permission, config('school_permissions.catalog', []), true)) {
            return false;
        }

        $roleMap = config('school_permissions.roles', []);

        foreach (array_unique($roles) as $role) {
            $granted = $roleMap[$role] ?? [];

            if (in_array('*', $granted, true) || in_array($permission, $granted, true)) {
                return true;
            }
        }

        return false;
    }
}

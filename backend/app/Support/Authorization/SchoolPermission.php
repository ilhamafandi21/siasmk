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

        $defaults = config('school_permissions.roles', []);

        foreach (array_unique($roles) as $role) {
            if (! array_key_exists($role, $defaults)) {
                continue;
            }

            $override = DB::connection('tenant')
                ->table('role_permission_overrides')
                ->where('role_key', $role)
                ->where('permission_key', $permission)
                ->value('is_granted');

            if ($override !== null) {
                if ((bool) $override) {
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

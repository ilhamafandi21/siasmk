<?php

namespace App\Support\Authorization;

final class SchoolPermission
{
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

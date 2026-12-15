<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SchoolAccessControlController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = array_keys(config('school_permissions.roles', []));
        $catalog = config('school_permissions.catalog', []);
        $overrides = DB::connection('tenant')->table('role_permission_overrides')
            ->orderBy('role_key')->orderBy('permission_key')->get()
            ->keyBy(fn ($row) => $row->role_key.'.'.$row->permission_key);

        $matrix = [];
        foreach ($roles as $role) {
            foreach ($catalog as $permission) {
                $key = $role.'.'.$permission;
                $override = $overrides->get($key);
                $defaults = config('school_permissions.roles', [])[$role] ?? [];
                $defaultGranted = in_array('*', $defaults, true) || in_array($permission, $defaults, true);
                $matrix[] = [
                    'role_key' => $role,
                    'permission_key' => $permission,
                    'default_granted' => $defaultGranted,
                    'granted' => $override === null ? $defaultGranted : (bool) $override->is_granted,
                    'overridden' => $override !== null,
                ];
            }
        }

        return response()->json(['data' => $matrix]);
    }

    public function update(
        Request $request,
        string $roleKey,
        string $permissionKey,
        PlatformAuditEventWriter $audit,
        TenantContext $context
    ): JsonResponse {
        $roles = array_keys(config('school_permissions.roles', []));
        $catalog = config('school_permissions.catalog', []);

        if (! in_array($roleKey, $roles, true)) {
            throw ValidationException::withMessages(['role_key' => ['Role tidak dikenal.']]);
        }

        if (! in_array($permissionKey, $catalog, true)) {
            throw ValidationException::withMessages(['permission_key' => ['Permission tidak dikenal.']]);
        }

        $data = $request->validate([
            'granted' => ['required', 'boolean'],
        ]);

        $connection = DB::connection('tenant');
        abort_unless(
            $connection->getSchemaBuilder()->hasTable('role_permission_overrides'),
            409,
            'Tenant schema is not up to date. Run the tenant migration command before managing role permissions.'
        );
        $now = now();

        $previous = $connection->transaction(function () use ($connection, $roleKey, $permissionKey, $data, $request, $now): ?bool {
            $existing = $connection->table('role_permission_overrides')
                ->where('role_key', $roleKey)
                ->where('permission_key', $permissionKey)
                ->lockForUpdate()
                ->first();

            $defaultRoles = config('school_permissions.roles', []);
            $defaultPermissions = $defaultRoles[$roleKey] ?? [];
            $defaultGranted = in_array('*', $defaultPermissions, true)
                || in_array($permissionKey, $defaultPermissions, true);
            $previous = $existing === null
                ? $defaultGranted
                : (bool) $existing->is_granted;

            $values = [
                'is_granted' => (bool) $data['granted'],
                'updated_by' => $request->user()->id,
                'updated_at' => $now,
            ];

            if ($existing) {
                $connection->table('role_permission_overrides')
                    ->where('id', $existing->id)
                    ->update($values);
            } else {
                $connection->table('role_permission_overrides')->insert($values + [
                    'role_key' => $roleKey,
                    'permission_key' => $permissionKey,
                    'created_at' => $now,
                ]);
            }

            return $previous;
        });

        $audit->record(
            'school.access_control.permission_updated',
            $request->user()->id,
            $context->id(),
            'role_permission_overrides',
            $roleKey.'.'.$permissionKey,
            [
                'previous_granted' => $previous,
                'granted' => (bool) $data['granted'],
            ],
            $request
        );

        return response()->json([
            'message' => 'Permission role berhasil diperbarui.',
            'data' => [
                'role_key' => $roleKey,
                'permission_key' => $permissionKey,
                'default_granted' => in_array('*', config('school_permissions.roles', [])[$roleKey] ?? [], true)
                    || in_array($permissionKey, config('school_permissions.roles', [])[$roleKey] ?? [], true),
                'granted' => (bool) $data['granted'],
                'overridden' => true,
            ],
        ]);
    }
}

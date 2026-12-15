<?php

namespace App\Http\Middleware;

use App\Support\Authorization\SchoolPermission;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSchoolPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        $tenantId = app(TenantContext::class)->id();

        if (! $user || ! $tenantId || $permissions === []) {
            return response()->json(['message' => 'Forbidden for the current school permission.'], 403);
        }

        $isPlatformAdministrator = $user->platformRoles()
            ->where('status', 'active')
            ->whereIn('role_key', ['platform_super_admin', 'platform_admin'])
            ->exists();

        if ($isPlatformAdministrator) {
            return $next($request);
        }

        $roles = $user->tenantMemberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->pluck('role_key')
            ->all();

        foreach ($permissions as $permission) {
            if (SchoolPermission::allowsInTenant($roles, $permission)) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'Forbidden for the current school permission.'], 403);
    }
}

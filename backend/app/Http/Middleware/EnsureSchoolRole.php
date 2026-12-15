<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSchoolRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $tenantId = app(TenantContext::class)->id();

        $isPlatformAdministrator = $user?->platformRoles()
            ->where('status', 'active')
            ->whereIn('role_key', ['platform_super_admin', 'platform_admin'])
            ->exists();

        if ($isPlatformAdministrator) {
            return $next($request);
        }

        $allowed = $user?->tenantMemberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereIn('role_key', $roles)
            ->exists();

        if (!$allowed) {
            return response()->json(['message' => 'Forbidden for the current school role.'], 403);
        }

        return $next($request);
    }
}

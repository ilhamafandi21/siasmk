<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantConnectionManager;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantConnectionManager $connections,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Header is only a tenant selector. Membership is always checked against the platform DB.
        $slug = $request->header('X-Tenant-Slug');
        $isPlatformAdministrator = $user->platformRoles()
            ->where('status', 'active')
            ->whereIn('role_key', ['platform_super_admin', 'platform_admin'])
            ->exists();

        if ($isPlatformAdministrator && $slug) {
            $tenant = Tenant::query()
                ->where('slug', $slug)
                ->where('status', 'active')
                ->first();

            if ($tenant) {
                try {
                    $this->connections->connect($tenant);
                    $this->context->set($tenant);
                    return $next($request);
                } finally {
                    $this->context->clear();
                    $this->connections->disconnect();
                }
            }
        }

        $membershipQuery = $user->tenantMemberships()
            ->where('status', 'active')
            ->with('tenant');

        if ($slug) {
            $membershipQuery->whereHas('tenant', fn ($query) => $query->where('slug', $slug));
        }

        $membership = $membershipQuery->first();

        if (!$membership || !$membership->tenant || !$membership->tenant->isActive()) {
            return response()->json(['message' => 'No active school membership found.'], 403);
        }

        $tenant = $membership->tenant;

        try {
            $this->connections->connect($tenant);
            $this->context->set($tenant);
            $request->attributes->set('siasmk.tenant_membership_id', $membership->id);

            return $next($request);
        } finally {
            $this->context->clear();
            $this->connections->disconnect();
        }
    }
}

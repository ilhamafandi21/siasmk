<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantConnectionManager;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveInvitationTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantConnectionManager $connections,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user(), 401, 'Unauthenticated.');
        $slug = $request->header('X-Tenant-Slug');
        abort_unless(is_string($slug) && $slug !== '', 400, 'X-Tenant-Slug header is required.');

        $tenant = Tenant::query()->where('slug', $slug)->where('status', 'active')->first();
        abort_unless($tenant, 404, 'School tenant not found.');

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

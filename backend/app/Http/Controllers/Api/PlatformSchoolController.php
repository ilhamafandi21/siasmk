<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Audit\PlatformAuditEventWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

final class PlatformSchoolController extends Controller
{
    public function tenants(): JsonResponse
    {
        $tenants = Tenant::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'status']);

        return response()->json(['data' => $tenants]);
    }

    public function provision(Request $request, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ]);

        $name = trim($data['name']);
        $slug = strtolower(trim($data['slug']));

        abort_if(Tenant::query()->exists(), 409, 'This installation already has its single school.');
        abort_if(Tenant::query()->where('slug', $slug)->exists(), 409, 'School slug is already registered.');

        $exitCode = Artisan::call('siasmk:tenant-provision', [
            'name' => $name,
            'slug' => $slug,
        ]);
        $commandOutput = trim(Artisan::output());

        abort_unless($exitCode === 0, 422, $commandOutput ?: 'School setup failed. Please retry or check the API logs.');

        $tenant = Tenant::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();
        $membership = $request->user()->tenantMemberships()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'role_key' => 'school_administrator'],
            ['status' => 'active'],
        );

        $audit->record(
            eventKey: 'tenant.provisioned.by_platform_admin',
            actorUserId: $request->user()->id,
            tenantId: $tenant->id,
            subjectType: Tenant::class,
            subjectId: (string) $tenant->id,
            metadata: ['name' => $tenant->name, 'slug' => $tenant->slug, 'membership_id' => $membership->id],
            request: $request,
        );

        return response()->json([
            'message' => 'School created and ready to use.',
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
            ],
        ], 201);
    }
}

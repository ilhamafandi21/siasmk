<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TenantRegistrationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'contact_name' => ['required', 'string', 'max:180'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        abort_if(DB::connection('pgsql')->table('tenants')->where('slug', $data['slug'])->exists(), 409, 'School slug is already registered.');
        abort_if(DB::connection('pgsql')->table('tenant_registration_requests')
            ->where('slug', $data['slug'])->whereIn('status', ['pending', 'approved', 'provisioning'])->exists(),
            409, 'A registration request for this school slug is already being processed.');

        $id = DB::connection('pgsql')->table('tenant_registration_requests')->insertGetId($data + [
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Permohonan pendaftaran sekolah diterima untuk ditinjau oleh administrator platform.',
            'request_id' => $id,
            'status' => 'pending',
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $query = DB::connection('pgsql')->table('tenant_registration_requests')->orderByDesc('created_at');
        if ($status) {
            abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'provisioned'], true), 422, 'Invalid registration status filter.');
            $query->where('status', $status);
        }
        return response()->json($query->paginate(50));
    }

    public function review(Request $request, int $requestId, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:3000'],
        ]);

        $registration = DB::connection('pgsql')->transaction(function () use ($request, $requestId, $data) {
            $record = DB::connection('pgsql')->table('tenant_registration_requests')->where('id', $requestId)->lockForUpdate()->first();
            abort_if(!$record, 404, 'Registration request not found.');
            abort_unless($record->status === 'pending', 409, 'Only pending requests can be reviewed.');
            if ($data['decision'] === 'approve') {
                abort_if(DB::connection('pgsql')->table('tenants')->where('slug', $record->slug)->exists(), 409, 'Tenant slug has already been provisioned.');
            }
            DB::connection('pgsql')->table('tenant_registration_requests')->where('id', $requestId)->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'] ?? null,
                'updated_at' => now(),
            ]);
            return $record;
        });

        $audit->record(
            eventKey: 'platform.tenant_registration.reviewed',
            actorUserId: $request->user()->id,
            subjectType: 'tenant_registration_requests',
            subjectId: (string) $requestId,
            metadata: ['decision' => $data['decision'], 'slug' => $registration->slug],
            request: $request,
        );

        return response()->json(['message' => 'Registration request reviewed.', 'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected']);
    }
}

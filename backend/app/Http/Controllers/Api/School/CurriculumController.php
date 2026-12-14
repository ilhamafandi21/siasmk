<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CurriculumController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('curriculum_versions')->orderByDesc('effective_from')->paginate(30));
    }

    public function create(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'reference_code' => ['nullable', 'string', 'max:80'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'configuration' => ['sometimes', 'array'],
        ]);
        $configuration = $data['configuration'] ?? [];
        unset($data['configuration']);
        $id = DB::connection('tenant')->table('curriculum_versions')->insertGetId($data + [
            'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.curriculum.created', $request->user()->id, $context->id(), 'curriculum_versions', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->first()], 201);
    }

    public function submit(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->where('status', 'draft')->update(['status' => 'review', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Draft curriculum not found.');
        $audit->record('school.curriculum.submitted', $request->user()->id, $context->id(), 'curriculum_versions', (string) $id, [], $request);
        return response()->json(['message' => 'Curriculum submitted for review.']);
    }

    public function review(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:2000']]);
        $curriculum = DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->where('status', 'review')->first();
        abort_if(!$curriculum, 404, 'Curriculum awaiting review not found.');

        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        if (in_array('vice_principal_curriculum', $roles, true) && $curriculum->vice_principal_reviewed_at === null) {
            DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->update([
                'vice_principal_reviewed_by' => $request->user()->id,
                'vice_principal_reviewed_at' => now(),
                'vice_principal_note' => $data['note'] ?? null,
                'status' => $data['decision'] === 'rejected' ? 'rejected' : 'review',
                'updated_at' => now(),
            ]);
            $status = $data['decision'] === 'rejected' ? 'rejected' : 'review';
        } elseif (in_array('principal', $roles, true) && $curriculum->vice_principal_reviewed_at !== null) {
            DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->update([
                'approved_by' => $data['decision'] === 'approved' ? $request->user()->id : null,
                'approved_at' => $data['decision'] === 'approved' ? now() : null,
                'principal_note' => $data['note'] ?? null,
                'status' => $data['decision'],
                'updated_at' => now(),
            ]);
            $status = $data['decision'];
        } else {
            abort(403, 'Curriculum approval must follow Vice Principal Curriculum then Principal.');
        }

        $audit->record('school.curriculum.reviewed', $request->user()->id, $context->id(), 'curriculum_versions', (string) $id, ['decision' => $data['decision'], 'status' => $status], $request);
        return response()->json(['message' => 'Curriculum review saved.', 'status' => $status]);
    }

    public function activate(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $curriculum = DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->where('status', 'approved')->first();
        abort_if(!$curriculum, 404, 'Approved curriculum not found.');

        DB::connection('tenant')->transaction(function () use ($id, $request): void {
            DB::connection('tenant')->table('curriculum_versions')->where('status', 'active')->update(['status' => 'archived', 'updated_at' => now()]);
            DB::connection('tenant')->table('curriculum_versions')->where('id', $id)->update([
                'status' => 'active',
                'activated_by' => $request->user()->id,
                'activated_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $audit->record('school.curriculum.activated', $request->user()->id, $context->id(), 'curriculum_versions', (string) $id, [], $request);
        return response()->json(['message' => 'Curriculum activated.']);
    }
}

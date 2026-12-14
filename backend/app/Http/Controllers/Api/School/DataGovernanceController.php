<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DataGovernanceController extends Controller
{
    public function consents(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('consent_records')->orderByDesc('granted_at');
        if ($request->filled('subject_type')) $query->where('subject_type', $request->string('subject_type')->toString());
        if ($request->filled('subject_id')) $query->where('subject_id', (int) $request->query('subject_id'));
        return response()->json($query->paginate(50));
    }

    public function grantConsent(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', 'in:student,guardian,staff'],
            'subject_id' => ['required', 'integer'],
            'consent_type' => ['required', 'string', 'max:60'],
            'purpose' => ['required', 'string', 'max:180'],
            'evidence_reference' => ['nullable', 'string', 'max:255'],
        ]);
        $table = match ($data['subject_type']) {
            'student' => 'students', 'guardian' => 'guardians', 'staff' => 'staff_profiles',
        };
        abort_unless(DB::connection('tenant')->table($table)->where('id', $data['subject_id'])->exists(), 404, 'Consent subject not found.');
        $id = DB::connection('tenant')->table('consent_records')->insertGetId([
            ...$data, 'status' => 'granted', 'recorded_by' => $request->user()->id,
            'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.privacy.consent_granted', $request->user()->id, $context->id(), 'consent_records', (string) $id, ['subject_type' => $data['subject_type'], 'subject_id' => $data['subject_id'], 'consent_type' => $data['consent_type']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('consent_records')->where('id', $id)->first()], 201);
    }

    public function withdrawConsent(Request $request, int $consentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('consent_records')->where('id', $consentId)->where('status', 'granted')->update([
            'status' => 'withdrawn', 'withdrawn_by' => $request->user()->id, 'withdrawn_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Active consent record not found.');
        $audit->record('school.privacy.consent_withdrawn', $request->user()->id, $context->id(), 'consent_records', (string) $consentId, [], $request);
        return response()->json(['message' => 'Consent withdrawn.']);
    }

    public function dataSubjectRequests(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('data_subject_requests')->orderByDesc('received_at');
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createDataSubjectRequest(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'request_number' => ['required', 'string', 'max:60'],
            'subject_type' => ['required', 'in:student,guardian,staff'],
            'subject_id' => ['required', 'integer'],
            'request_type' => ['required', 'in:access,rectify,erase,restrict,object'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'due_at' => ['nullable', 'date'],
            'received_at' => ['nullable', 'date'],
        ]);
        $table = match ($data['subject_type']) {
            'student' => 'students', 'guardian' => 'guardians', 'staff' => 'staff_profiles',
        };
        abort_unless(DB::connection('tenant')->table($table)->where('id', $data['subject_id'])->exists(), 404, 'Data subject not found.');
        $id = DB::connection('tenant')->table('data_subject_requests')->insertGetId([
            ...$data, 'status' => 'submitted', 'received_at' => $data['received_at'] ?? now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.privacy.data_subject_request_created', $request->user()->id, $context->id(), 'data_subject_requests', (string) $id, ['request_type' => $data['request_type']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('data_subject_requests')->where('id', $id)->first()], 201);
    }

    public function updateDataSubjectRequest(Request $request, int $requestId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:in_review,fulfilled,rejected'],
            'response_note' => ['required', 'string', 'min:5', 'max:5000'],
        ]);
        $requestRow = DB::connection('tenant')->table('data_subject_requests')->where('id', $requestId)->whereIn('status', ['submitted', 'in_review'])->first();
        abort_if(!$requestRow, 404, 'Open data subject request not found.');
        DB::connection('tenant')->table('data_subject_requests')->where('id', $requestId)->update([
            'status' => $data['status'], 'response_note' => $data['response_note'],
            'handled_by' => $request->user()->id,
            'completed_at' => in_array($data['status'], ['fulfilled', 'rejected'], true) ? now() : null,
            'updated_at' => now(),
        ]);
        $audit->record('school.privacy.data_subject_request_updated', $request->user()->id, $context->id(), 'data_subject_requests', (string) $requestId, ['status' => $data['status']], $request);
        return response()->json(['message' => 'Data subject request updated.']);
    }

    public function securityIncidents(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('security_incidents')->orderByDesc('detected_at')->paginate(50));
    }

    public function createSecurityIncident(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'incident_number' => ['required', 'string', 'max:60'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'incident_type' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'min:10', 'max:10000'],
            'detected_at' => ['required', 'date'],
            'legal_notification_due_at' => ['nullable', 'date'],
        ]);
        $id = DB::connection('tenant')->table('security_incidents')->insertGetId($data + [
            'status' => 'open', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.security.incident_created', $request->user()->id, $context->id(), 'security_incidents', (string) $id, ['severity' => $data['severity'], 'incident_type' => $data['incident_type']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('security_incidents')->where('id', $id)->first()], 201);
    }

    public function updateSecurityIncident(Request $request, int $incidentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,investigating,contained,resolved,closed'],
            'contained_at' => ['nullable', 'date'], 'notified_at' => ['nullable', 'date'],
            'resolution' => ['nullable', 'string', 'max:10000'],
        ]);
        $updated = DB::connection('tenant')->table('security_incidents')->where('id', $incidentId)->whereNotIn('status', ['closed'])->update($data + ['updated_at' => now()]);
        abort_if(!$updated, 404, 'Open security incident not found.');
        $audit->record('school.security.incident_updated', $request->user()->id, $context->id(), 'security_incidents', (string) $incidentId, ['status' => $data['status']], $request);
        return response()->json(['message' => 'Security incident updated.']);
    }

    public function whatsappConsents(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('whatsapp_consents')->orderByDesc('granted_at')->paginate(50));
    }

    public function recordWhatsappConsent(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:40'],
            'purpose' => ['required', 'string', 'max:120'],
            'consent_source' => ['required', 'string', 'max:60'],
        ]);
        $id = DB::connection('tenant')->table('whatsapp_consents')->insertGetId($data + [
            'status' => 'granted', 'granted_at' => now(), 'recorded_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.communication.whatsapp_opt_in', $request->user()->id, $context->id(), 'whatsapp_consents', (string) $id, ['recipient' => $data['recipient'], 'purpose' => $data['purpose']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('whatsapp_consents')->where('id', $id)->first()], 201);
    }

    public function withdrawWhatsappConsent(Request $request, int $consentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('whatsapp_consents')->where('id', $consentId)->where('status', 'granted')->update([
            'status' => 'withdrawn', 'withdrawn_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Active WhatsApp consent not found.');
        $audit->record('school.communication.whatsapp_opt_out', $request->user()->id, $context->id(), 'whatsapp_consents', (string) $consentId, [], $request);
        return response()->json(['message' => 'WhatsApp consent withdrawn.']);
    }
}

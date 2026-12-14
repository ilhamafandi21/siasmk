<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AbsenceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('absence_requests')
            ->join('students', 'students.id', '=', 'absence_requests.student_id')
            ->select('absence_requests.*', 'students.student_number', 'students.full_name')
            ->orderByDesc('absence_requests.created_at');
        if ($request->filled('status')) {
            $query->where('absence_requests.status', $request->string('status')->toString());
        }
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function review(Request $request, int $requestId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $absence = DB::connection('tenant')->table('absence_requests')->where('id', $requestId)->where('status', 'pending')->first();
        abort_if(!$absence, 404, 'Pending absence request not found.');

        DB::connection('tenant')->table('absence_requests')->where('id', $requestId)->update([
            'status' => $data['decision'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null,
            'updated_at' => now(),
        ]);

        $audit->record('school.absence.request_reviewed', $request->user()->id, $context->id(), 'absence_requests', (string) $requestId, ['decision' => $data['decision'], 'student_id' => $absence->student_id], $request);
        return response()->json(['message' => 'Absence request reviewed.']);
    }
}

<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ParentPortalController extends Controller
{
    private function guardianId(Request $request): int
    {
        $account = DB::connection('tenant')->table('guardian_user_accounts')
            ->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')
            ->whereNotNull('verified_at')
            ->first();
        abort_unless($account, 403, 'Verified guardian portal account required.');
        return (int) $account->guardian_id;
    }

    private function assertChildAccess(Request $request, int $studentId): void
    {
        $allowed = DB::connection('tenant')->table('student_guardians')
            ->where('guardian_id', $this->guardianId($request))
            ->where('student_id', $studentId)
            ->where('portal_access_enabled', true)
            ->exists();
        abort_unless($allowed, 404, 'Student is not linked to this guardian account.');
    }

    public function children(Request $request): JsonResponse
    {
        $guardianId = $this->guardianId($request);
        $items = DB::connection('tenant')->table('student_guardians')
            ->join('students', 'students.id', '=', 'student_guardians.student_id')
            ->where('student_guardians.guardian_id', $guardianId)
            ->where('student_guardians.portal_access_enabled', true)
            ->whereNull('students.deleted_at')
            ->select('students.id', 'students.student_number', 'students.full_name', 'students.status', 'student_guardians.relationship', 'student_guardians.is_primary')
            ->orderBy('students.full_name')->get();
        return response()->json(['data' => $items]);
    }

    public function attendance(Request $request, int $studentId): JsonResponse
    {
        $this->assertChildAccess($request, $studentId);
        $items = DB::connection('tenant')->table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_records.student_id', $studentId)
            ->select('attendance_sessions.attendance_date', 'attendance_sessions.session_type', 'attendance_records.attendance_status', 'attendance_records.recorded_at')
            ->orderByDesc('attendance_sessions.attendance_date')
            ->paginate(min(max((int) $request->query('per_page', 30), 1), 100));
        return response()->json($items);
    }

    public function grades(Request $request, int $studentId): JsonResponse
    {
        $this->assertChildAccess($request, $studentId);
        $items = DB::connection('tenant')->table('assessment_scores')
            ->join('assessments', 'assessments.id', '=', 'assessment_scores.assessment_id')
            ->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->where('assessment_scores.student_id', $studentId)
            ->whereIn('assessment_scores.status', ['submitted', 'locked'])
            ->select('subjects.name as subject_name', 'assessments.title', 'assessment_scores.score', 'assessments.maximum_score', 'assessment_scores.feedback', 'assessment_scores.status')
            ->orderByDesc('assessments.assessment_date')->paginate(30);
        return response()->json($items);
    }

    public function requestAbsence(Request $request, int $studentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $this->assertChildAccess($request, $studentId);
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason_type' => ['required', 'in:sick,family,permission,other'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $id = DB::connection('tenant')->table('absence_requests')->insertGetId($data + [
            'student_id' => $studentId,
            'status' => 'pending',
            'submitted_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.absence.requested_by_guardian', $request->user()->id, $context->id(), 'absence_requests', (string) $id, ['student_id' => $studentId], $request);
        return response()->json(['message' => 'Absence request submitted for school review.', 'id' => $id], 201);
    }
}

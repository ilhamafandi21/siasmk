<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportCardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('report_cards')
            ->join('students', 'students.id', '=', 'report_cards.student_id')
            ->join('academic_classes', 'academic_classes.id', '=', 'report_cards.academic_class_id')
            ->join('semesters', 'semesters.id', '=', 'report_cards.semester_id')
            ->select('report_cards.*', 'students.student_number', 'students.full_name', 'academic_classes.name as class_name', 'semesters.name as semester_name')
            ->orderByDesc('report_cards.id');
        if ($request->filled('class_id')) $query->where('report_cards.academic_class_id', (int) $request->query('class_id'));
        if ($request->filled('semester_id')) $query->where('report_cards.semester_id', (int) $request->query('semester_id'));
        if ($request->filled('status')) $query->where('report_cards.status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function show(int $reportCardId): JsonResponse
    {
        $card = DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->first();
        abort_if(!$card, 404, 'Report card not found.');
        $subjects = DB::connection('tenant')->table('report_card_subjects')
            ->join('subjects', 'subjects.id', '=', 'report_card_subjects.subject_id')
            ->where('report_card_id', $reportCardId)
            ->select('report_card_subjects.*', 'subjects.code as subject_code', 'subjects.name as subject_name')
            ->orderBy('subjects.name')->get();
        return response()->json(['data' => $card, 'subjects' => $subjects]);
    }

    public function generate(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(count(array_intersect($roles, ['school_administrator', 'principal', 'vice_principal_curriculum', 'homeroom_teacher'])) > 0, 403, 'You cannot generate report cards.');

        $data = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'semester_id' => ['required', 'integer', 'exists:tenant.semesters,id'],
            'homeroom_note' => ['nullable', 'string', 'max:5000'],
        ]);
        $semester = DB::connection('tenant')->table('semesters')->where('id', $data['semester_id'])->first();
        abort_if(!$semester, 404, 'Semester not found.');
        $class = DB::connection('tenant')->table('academic_classes')->where('id', $data['academic_class_id'])->first();
        abort_if(!$class || (int) $class->academic_year_id !== (int) $semester->academic_year_id, 422, 'Class and semester must belong to the same academic year.');

        $students = DB::connection('tenant')->table('student_enrollments')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.academic_class_id', $class->id)
            ->where('student_enrollments.academic_year_id', $semester->academic_year_id)
            ->where('student_enrollments.enrollment_status', 'active')
            ->whereNull('students.deleted_at')
            ->select('students.id', 'students.full_name')->get();
        abort_if($students->isEmpty(), 422, 'No active students found in this class.');

        $generated = DB::connection('tenant')->transaction(function () use ($data, $semester, $class, $students, $request): array {
            $created = 0;
            $skipped = 0;
            foreach ($students as $student) {
                $existing = DB::connection('tenant')->table('report_cards')->where('student_id', $student->id)->where('semester_id', $semester->id)->exists();
                if ($existing) { $skipped++; continue; }

                $attendance = DB::connection('tenant')->table('attendance_records')
                    ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
                    ->where('attendance_records.student_id', $student->id)
                    ->whereBetween('attendance_sessions.attendance_date', [$semester->starts_on, $semester->ends_on])
                    ->select('attendance_records.attendance_status')
                    ->get()->countBy('attendance_status')->all();

                $cardId = DB::connection('tenant')->table('report_cards')->insertGetId([
                    'student_id' => $student->id, 'academic_class_id' => $class->id,
                    'academic_year_id' => $semester->academic_year_id, 'semester_id' => $semester->id,
                    'status' => 'draft', 'attendance_summary' => json_encode($attendance, JSON_THROW_ON_ERROR),
                    'homeroom_note' => $data['homeroom_note'] ?? null, 'generated_by' => $request->user()->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $componentRows = DB::connection('tenant')->table('assessments')
                    ->join('assessment_scores', 'assessment_scores.assessment_id', '=', 'assessments.id')
                    ->leftJoin('assessment_components', 'assessment_components.id', '=', 'assessments.assessment_component_id')
                    ->where('assessments.academic_class_id', $class->id)
                    ->where('assessments.semester_id', $semester->id)
                    ->where('assessments.status', 'published')
                    ->where('assessment_scores.student_id', $student->id)
                    ->where('assessment_scores.status', 'locked')
                    ->whereNotNull('assessment_scores.score')
                    ->selectRaw('assessments.subject_id, assessments.assessment_component_id, AVG(assessment_scores.score) as component_average, COALESCE(MAX(assessment_components.weight_percent), 100) as component_weight')
                    ->groupBy('assessments.subject_id', 'assessments.assessment_component_id')->get();

                $bySubject = $componentRows->groupBy('subject_id');
                foreach ($bySubject as $subjectId => $components) {
                    $weightedTotal = 0.0; $weightTotal = 0.0;
                    foreach ($components as $component) {
                        $weight = (float) $component->component_weight;
                        $weightedTotal += (float) $component->component_average * $weight;
                        $weightTotal += $weight;
                    }
                    $score = $weightTotal > 0 ? round($weightedTotal / $weightTotal, 2) : null;
                    DB::connection('tenant')->table('report_card_subjects')->insert([
                        'report_card_id' => $cardId, 'subject_id' => (int) $subjectId,
                        'final_score' => $score, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $created++;
            }
            return compact('created', 'skipped');
        });

        $audit->record('school.academic.report_cards_generated', $request->user()->id, $context->id(), 'report_cards', null, [
            'class_id' => $class->id, 'semester_id' => $semester->id, ...$generated,
        ], $request);
        return response()->json(['message' => 'Report cards generated.', 'result' => $generated]);
    }

    public function submit(Request $request, int $reportCardId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(in_array('homeroom_teacher', $roles, true) || in_array('school_administrator', $roles, true), 403, 'Only the homeroom teacher may submit report cards.');
        $updated = DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->where('status', 'draft')->update(['status' => 'review', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Draft report card not found.');
        $audit->record('school.academic.report_card_submitted', $request->user()->id, $context->id(), 'report_cards', (string) $reportCardId, [], $request);
        return response()->json(['message' => 'Report card submitted for review.']);
    }

    public function review(Request $request, int $reportCardId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:3000']]);
        $card = DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->where('status', 'review')->first();
        abort_if(!$card, 404, 'Report card awaiting review not found.');
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        if (in_array('vice_principal_curriculum', $roles, true)) {
            $status = $data['decision'] === 'approved' ? 'reviewed' : 'rejected';
            DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->update([
                'status' => $status, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                'vice_principal_note' => $data['note'] ?? null, 'updated_at' => now(),
            ]);
        } else {
            abort(403, 'Vice Principal Curriculum must review report cards first.');
        }
        $audit->record('school.academic.report_card_reviewed', $request->user()->id, $context->id(), 'report_cards', (string) $reportCardId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Report card review saved.', 'status' => $status]);
    }

    public function approve(Request $request, int $reportCardId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(in_array('principal', $roles, true), 403, 'Only the Principal may approve report cards.');
        $updated = DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->where('status', 'reviewed')->update([
            'status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Reviewed report card not found.');
        $audit->record('school.academic.report_card_approved', $request->user()->id, $context->id(), 'report_cards', (string) $reportCardId, [], $request);
        return response()->json(['message' => 'Report card approved.']);
    }

    public function publish(Request $request, int $reportCardId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(in_array('principal', $roles, true) || in_array('school_administrator', $roles, true), 403, 'Only the Principal or School Administrator may publish report cards.');
        $updated = DB::connection('tenant')->table('report_cards')->where('id', $reportCardId)->where('status', 'approved')->update([
            'status' => 'published', 'published_by' => $request->user()->id, 'published_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Approved report card not found.');
        $audit->record('school.academic.report_card_published', $request->user()->id, $context->id(), 'report_cards', (string) $reportCardId, [], $request);
        return response()->json(['message' => 'Report card published.']);
    }
}

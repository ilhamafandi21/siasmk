<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\School\StaffAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssessmentController extends Controller
{
    public function components(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('assessment_components')->orderBy('name')->get());
    }

    public function createComponent(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'component_type' => ['required', 'in:daily,project,midterm,final,practical,pkl,ukk,portfolio,certification'],
            'weight_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_required' => ['sometimes', 'boolean'],
        ]);

        $id = DB::connection('tenant')->table('assessment_components')->insertGetId($data + [
            'is_required' => $data['is_required'] ?? true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.assessment_component.created', $request->user()->id, $context->id(), 'assessment_components', (string) $id, [], $request);

        return response()->json(['data' => DB::connection('tenant')->table('assessment_components')->where('id', $id)->first()], 201);
    }

    public function assessments(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('assessments')
            ->join('academic_classes', 'academic_classes.id', '=', 'assessments.academic_class_id')
            ->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->join('semesters', 'semesters.id', '=', 'assessments.semester_id')
            ->select('assessments.*', 'academic_classes.name as class_name', 'subjects.name as subject_name', 'semesters.name as semester_name')
            ->orderByDesc('assessments.id');

        if ($request->filled('class_id')) {
            $query->where('assessments.academic_class_id', (int) $request->query('class_id'));
        }
        if ($request->filled('semester_id')) {
            $query->where('assessments.semester_id', (int) $request->query('semester_id'));
        }
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function createAssessment(Request $request, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $data = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'],
            'semester_id' => ['required', 'integer', 'exists:tenant.semesters,id'],
            'assessment_component_id' => ['nullable', 'integer', 'exists:tenant.assessment_components,id'],
            'title' => ['required', 'string', 'max:180'],
            'assessment_type' => ['required', 'in:quiz,assignment,project,midterm,final,practical,pkl,ukk,portfolio'],
            'assessment_date' => ['nullable', 'date'],
            'maximum_score' => ['sometimes', 'numeric', 'gt:0', 'max:100000'],
        ]);

        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $staffAuthorization->assertCanTeach($request, (int) $data['academic_class_id'], (int) $data['subject_id']);
        }

        $id = DB::connection('tenant')->table('assessments')->insertGetId($data + [
            'maximum_score' => $data['maximum_score'] ?? 100,
            'status' => 'draft',
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.assessment.created', $request->user()->id, $context->id(), 'assessments', (string) $id, ['class_id' => $data['academic_class_id'], 'subject_id' => $data['subject_id']], $request);

        return response()->json(['data' => DB::connection('tenant')->table('assessments')->where('id', $id)->first()], 201);
    }

    public function publishAssessment(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $assessment = DB::connection('tenant')->table('assessments')->where('id', $id)->first();
        abort_if(!$assessment || $assessment->status !== 'draft', 404, 'Draft assessment not found.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            abort_unless((int) $assessment->created_by === (int) $request->user()->id, 403, 'Only the assessment creator may publish it.');
        }

        $updated = DB::connection('tenant')->table('assessments')->where('id', $id)->where('status', 'draft')->update([
            'status' => 'published',
            'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Draft assessment not found.');

        $audit->record('school.assessment.published', $request->user()->id, $context->id(), 'assessments', (string) $id, [], $request);
        return response()->json(['message' => 'Assessment published.']);
    }

    public function recordScore(Request $request, int $assessmentId, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'score' => ['required', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:3000'],
        ]);

        $assessment = DB::connection('tenant')->table('assessments')->where('id', $assessmentId)->first();
        abort_if(!$assessment || $assessment->status !== 'published', 404, 'Published assessment not found.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $staffAuthorization->assertCanTeach($request, (int) $assessment->academic_class_id, (int) $assessment->subject_id);
        }
        abort_if((float) $data['score'] > (float) $assessment->maximum_score, 422, 'Score exceeds the assessment maximum.');

        $enrolled = DB::connection('tenant')->table('student_enrollments')
            ->where('student_id', $data['student_id'])
            ->where('academic_class_id', $assessment->academic_class_id)
            ->where('enrollment_status', 'active')
            ->exists();
        abort_unless($enrolled, 422, 'Student is not enrolled in this class.');

        $existing = DB::connection('tenant')->table('assessment_scores')
            ->where('assessment_id', $assessmentId)
            ->where('student_id', $data['student_id'])
            ->first();
        abort_if($existing && $existing->status === 'locked', 409, 'Locked grade cannot be edited. Submit a grade change request.');

        DB::connection('tenant')->table('assessment_scores')->updateOrInsert(
            ['assessment_id' => $assessmentId, 'student_id' => $data['student_id']],
            $data + ['status' => 'submitted', 'graded_by' => $request->user()->id, 'graded_at' => now(), 'created_at' => $existing?->created_at ?? now(), 'updated_at' => now()],
        );

        $score = DB::connection('tenant')->table('assessment_scores')->where('assessment_id', $assessmentId)->where('student_id', $data['student_id'])->first();
        $audit->record('school.assessment.score_recorded', $request->user()->id, $context->id(), 'assessment_scores', (string) $score->id, ['assessment_id' => $assessmentId, 'student_id' => $data['student_id']], $request);

        return response()->json(['data' => $score]);
    }

    public function lockGrades(Request $request, int $assessmentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $assessment = DB::connection('tenant')->table('assessments')->where('id', $assessmentId)->first();
        abort_if(!$assessment || $assessment->status !== 'published', 404, 'Published assessment not found.');

        $count = DB::connection('tenant')->table('assessment_scores')->where('assessment_id', $assessmentId)->where('status', 'submitted')->count();
        abort_if($count === 0, 422, 'No submitted grades to lock.');

        DB::connection('tenant')->transaction(function () use ($assessmentId): void {
            DB::connection('tenant')->table('assessment_scores')->where('assessment_id', $assessmentId)->where('status', 'submitted')->update(['status' => 'locked', 'updated_at' => now()]);
            DB::connection('tenant')->table('assessments')->where('id', $assessmentId)->update(['status' => 'locked', 'updated_at' => now()]);
        });

        $audit->record('school.assessment.grades_locked', $request->user()->id, $context->id(), 'assessments', (string) $assessmentId, ['locked_score_count' => $count], $request);
        return response()->json(['message' => 'Grades locked.', 'locked_count' => $count]);
    }

    public function requestGradeChange(Request $request, int $scoreId, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $data = $request->validate([
            'requested_score' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $score = DB::connection('tenant')->table('assessment_scores')->where('id', $scoreId)->first();
        abort_if(!$score || $score->status !== 'locked', 404, 'Locked grade not found.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            abort_unless((int) $score->graded_by === (int) $request->user()->id, 403, 'Only the grading teacher may request a grade change.');
        }

        $assessment = DB::connection('tenant')->table('assessments')->where('id', $score->assessment_id)->first();
        abort_if((float) $data['requested_score'] > (float) $assessment->maximum_score, 422, 'Requested score exceeds maximum.');

        $id = DB::connection('tenant')->table('grade_change_requests')->insertGetId([
            'assessment_score_id' => $scoreId,
            'previous_score' => $score->score,
            'requested_score' => $data['requested_score'],
            'reason' => $data['reason'],
            'status' => 'pending',
            'requested_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.grade_change.requested', $request->user()->id, $context->id(), 'grade_change_requests', (string) $id, ['assessment_score_id' => $scoreId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('grade_change_requests')->where('id', $id)->first()], 201);
    }

    public function reviewGradeChange(Request $request, int $requestId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['nullable', 'string', 'max:2000']]);
        $change = DB::connection('tenant')->table('grade_change_requests')->where('id', $requestId)->where('status', 'pending')->first();
        abort_if(!$change, 404, 'Pending grade change request not found.');

        DB::connection('tenant')->transaction(function () use ($change, $data, $request): void {
            if ($data['decision'] === 'approved') {
                DB::connection('tenant')->table('assessment_scores')->where('id', $change->assessment_score_id)->update([
                    'score' => $change->requested_score,
                    'status' => 'locked',
                    'graded_by' => $request->user()->id,
                    'graded_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::connection('tenant')->table('grade_change_requests')->where('id', $change->id)->update([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
                'updated_at' => now(),
            ]);
        });

        $audit->record('school.grade_change.reviewed', $request->user()->id, $context->id(), 'grade_change_requests', (string) $requestId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Grade change request reviewed.']);
    }
}

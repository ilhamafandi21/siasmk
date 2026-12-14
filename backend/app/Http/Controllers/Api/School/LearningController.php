<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\School\StaffAuthorization;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LearningController extends Controller
{
    public function assignments(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('learning_assignments')->orderByDesc('id');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $profileId = $staff->profileId($request);
            $query->whereExists(function ($subquery) use ($profileId): void {
                $subquery->selectRaw('1')->from('staff_class_assignments as sca')
                    ->whereColumn('sca.academic_class_id', 'learning_assignments.academic_class_id')
                    ->where('sca.staff_profile_id', $profileId)->where('sca.status', 'active')
                    ->where(function ($scope): void {
                        $scope->whereColumn('sca.subject_id', 'learning_assignments.subject_id')
                            ->orWhere(function ($homeroom): void {
                                $homeroom->whereNull('sca.subject_id')->where('sca.assignment_type', 'homeroom');
                            });
                    });
            });
        }
        if ($request->filled('class_id')) $query->where('academic_class_id', (int) $request->query('class_id'));
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createAssignment(Request $request, StaffAuthorization $staff, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'],
            'semester_id' => ['required', 'integer', 'exists:tenant.semesters,id'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'assignment_type' => ['required', 'in:homework,project,practical,portfolio'],
            'available_from' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:available_from'],
            'maximum_score' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ]);
        $staff->assertCanTeach($request, (int) $data['academic_class_id'], (int) $data['subject_id']);
        $classYear = DB::connection('tenant')->table('academic_classes')->where('id', $data['academic_class_id'])->value('academic_year_id');
        $semesterYear = DB::connection('tenant')->table('semesters')->where('id', $data['semester_id'])->value('academic_year_id');
        abort_unless((int) $classYear === (int) $semesterYear, 422, 'Class and semester must belong to the same academic year.');
        $id = DB::connection('tenant')->table('learning_assignments')->insertGetId($data + [
            'status' => 'draft', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.learning.assignment_created', $request->user()->id, $context->id(), 'learning_assignments', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('learning_assignments')->where('id', $id)->first()], 201);
    }

    public function publishAssignment(Request $request, int $assignmentId, StaffAuthorization $staff, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $assignment = DB::connection('tenant')->table('learning_assignments')->where('id', $assignmentId)->where('status', 'draft')->first();
        abort_if(!$assignment, 404, 'Draft assignment not found.');
        $staff->assertCanTeach($request, (int) $assignment->academic_class_id, (int) $assignment->subject_id);
        $updated = DB::connection('tenant')->table('learning_assignments')->where('id', $assignmentId)->where('status', 'draft')->update(['status' => 'published', 'updated_at' => now()]);
        abort_if(!$updated, 409, 'Assignment state changed.');
        $audit->record('school.learning.assignment_published', $request->user()->id, $context->id(), 'learning_assignments', (string) $assignmentId, [], $request);
        return response()->json(['message' => 'Assignment published.']);
    }

    public function submitAssignment(Request $request, int $assignmentId, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate(['submission_text' => ['required', 'string', 'min:1', 'max:20000']]);
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $assignment = DB::connection('tenant')->table('learning_assignments')->where('id', $assignmentId)->where('status', 'published')->first();
        abort_if(!$assignment, 404, 'Published assignment not found.');
        abort_unless(DB::connection('tenant')->table('student_enrollments')->where('student_id', $account->student_id)
            ->where('academic_class_id', $assignment->academic_class_id)->where('enrollment_status', 'active')->exists(), 403, 'Student is not enrolled in this class.');
        $status = $assignment->due_at && now()->greaterThan($assignment->due_at) ? 'late' : 'submitted';
        try {
            $id = DB::connection('tenant')->table('assignment_submissions')->insertGetId([
                'assignment_id' => $assignmentId, 'student_id' => $account->student_id,
                'submission_text' => $data['submission_text'], 'submitted_at' => now(),
                'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') throw ValidationException::withMessages(['submission' => ['A submission already exists for this assignment. Contact the teacher if you need a resubmission.']]);
            throw $exception;
        }
        $audit->record('school.learning.assignment_submitted', $request->user()->id, $context->id(), 'assignment_submissions', (string) $id, ['assignment_id' => $assignmentId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('assignment_submissions')->where('id', $id)->first()], 201);
    }

    public function submissions(Request $request, int $assignmentId, StaffAuthorization $staff): JsonResponse
    {
        $assignment = DB::connection('tenant')->table('learning_assignments')->where('id', $assignmentId)->first();
        abort_if(!$assignment, 404, 'Assignment not found.');
        $staff->assertCanTeach($request, (int) $assignment->academic_class_id, (int) $assignment->subject_id);
        return response()->json(DB::connection('tenant')->table('assignment_submissions')
            ->join('students', 'students.id', '=', 'assignment_submissions.student_id')
            ->where('assignment_id', $assignmentId)
            ->select('assignment_submissions.*', 'students.student_number', 'students.full_name')
            ->orderBy('students.full_name')->paginate(50));
    }

    public function gradeSubmission(Request $request, int $submissionId, StaffAuthorization $staff, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate(['score' => ['required', 'numeric', 'min:0'], 'feedback' => ['nullable', 'string', 'max:5000']]);
        $submission = DB::connection('tenant')->table('assignment_submissions')->where('id', $submissionId)->first();
        abort_if(!$submission, 404, 'Assignment submission not found.');
        $assignment = DB::connection('tenant')->table('learning_assignments')->where('id', $submission->assignment_id)->first();
        $staff->assertCanTeach($request, (int) $assignment->academic_class_id, (int) $assignment->subject_id);
        abort_if((float) $data['score'] > (float) $assignment->maximum_score, 422, 'Score exceeds maximum assignment score.');
        DB::connection('tenant')->table('assignment_submissions')->where('id', $submissionId)->update([
            'score' => $data['score'], 'feedback' => $data['feedback'] ?? null,
            'status' => 'graded', 'graded_by' => $request->user()->id, 'graded_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.learning.assignment_graded', $request->user()->id, $context->id(), 'assignment_submissions', (string) $submissionId, ['score' => $data['score']], $request);
        return response()->json(['message' => 'Assignment graded.']);
    }

    public function questionBanks(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('question_banks')->orderBy('title');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $profileId = $staff->profileId($request);
            $query->whereExists(function ($subquery) use ($profileId): void {
                $subquery->selectRaw('1')->from('staff_class_assignments as sca')
                    ->whereColumn('sca.subject_id', 'question_banks.subject_id')
                    ->where('sca.staff_profile_id', $profileId)->where('sca.status', 'active');
            });
        }
        if ($request->filled('subject_id')) $query->where('subject_id', (int) $request->query('subject_id'));
        return response()->json($query->paginate(50));
    }

    public function createQuestionBank(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'], 'title' => ['required', 'string', 'max:180']]);
        $id = DB::connection('tenant')->table('question_banks')->insertGetId($data + ['status' => 'active', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.learning.question_bank_created', $request->user()->id, $context->id(), 'question_banks', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('question_banks')->where('id', $id)->first()], 201);
    }

    public function createQuestion(Request $request, int $bankId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'question_type' => ['required', 'in:multiple_choice,true_false,essay'],
            'prompt' => ['required', 'string', 'max:10000'], 'explanation' => ['nullable', 'string', 'max:5000'],
            'default_points' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'options' => ['sometimes', 'array'],
            'options.*.option_key' => ['required_with:options', 'string', 'max:12'],
            'options.*.option_text' => ['required_with:options', 'string', 'max:3000'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
        ]);
        $bank = DB::connection('tenant')->table('question_banks')->where('id', $bankId)->where('status', 'active')->first();
        abort_if(!$bank, 404, 'Active question bank not found.');
        $options = $data['options'] ?? [];
        if (in_array($data['question_type'], ['multiple_choice', 'true_false'], true)) {
            abort_if(count($options) < 2, 422, 'Objective questions require at least two options.');
            abort_if(count(array_filter($options, fn ($option) => (bool) ($option['is_correct'] ?? false))) !== 1, 422, 'Objective questions must have exactly one correct option.');
        } else {
            abort_if(count($options) > 0, 422, 'Essay questions cannot have answer options.');
        }
        $id = DB::connection('tenant')->transaction(function () use ($data, $options, $bankId): int {
            $questionId = DB::connection('tenant')->table('questions')->insertGetId([
                'question_bank_id' => $bankId, 'question_type' => $data['question_type'],
                'prompt' => $data['prompt'], 'explanation' => $data['explanation'] ?? null,
                'default_points' => $data['default_points'], 'metadata' => '{}',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($options as $option) {
                DB::connection('tenant')->table('question_options')->insert([
                    'question_id' => $questionId, 'option_key' => $option['option_key'],
                    'option_text' => $option['option_text'], 'is_correct' => $option['is_correct'] ?? false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $questionId;
        });
        $audit->record('school.learning.question_created', $request->user()->id, $context->id(), 'questions', (string) $id, ['bank_id' => $bankId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('questions')->where('id', $id)->first()], 201);
    }

    public function createExam(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'],
            'semester_id' => ['required', 'integer', 'exists:tenant.semesters,id'],
            'title' => ['required', 'string', 'max:180'], 'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'], 'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'question_ids' => ['required', 'array', 'min:1'], 'question_ids.*' => ['integer', 'distinct', 'exists:tenant.questions,id'],
        ]);
        $staff->assertCanTeach($request, (int) $data['academic_class_id'], (int) $data['subject_id']);
        $questions = DB::connection('tenant')->table('questions')
            ->join('question_banks', 'question_banks.id', '=', 'questions.question_bank_id')
            ->whereIn('questions.id', $data['question_ids'])->where('question_banks.subject_id', $data['subject_id'])
            ->where('questions.status', 'active')->select('questions.*')->get();
        abort_unless($questions->count() === count($data['question_ids']), 422, 'Every exam question must be active and belong to the selected subject.');

        $id = DB::connection('tenant')->transaction(function () use ($data, $questions, $request): int {
            $examId = DB::connection('tenant')->table('exam_sessions')->insertGetId([
                'academic_class_id' => $data['academic_class_id'], 'subject_id' => $data['subject_id'],
                'semester_id' => $data['semester_id'], 'title' => $data['title'],
                'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
                'duration_minutes' => $data['duration_minutes'], 'status' => 'draft',
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($questions->values() as $index => $question) {
                $options = DB::connection('tenant')->table('question_options')->where('question_id', $question->id)->orderBy('option_key')->get();
                $correct = $options->firstWhere('is_correct', true)?->option_key;
                $snapshotOptions = $options->map(fn ($option) => ['option_key' => $option->option_key, 'option_text' => $option->option_text])->values()->all();
                DB::connection('tenant')->table('exam_session_questions')->insert([
                    'exam_session_id' => $examId, 'question_id' => $question->id,
                    'question_type' => $question->question_type,
                    'display_order' => $index + 1, 'snapshot_prompt' => $question->prompt,
                    'snapshot_options' => json_encode($snapshotOptions, JSON_THROW_ON_ERROR),
                    'correct_answer_snapshot' => $correct, 'points' => $question->default_points,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $examId;
        });
        $audit->record('school.learning.exam_created', $request->user()->id, $context->id(), 'exam_sessions', (string) $id, ['question_count' => $questions->count()], $request);
        return response()->json(['data' => DB::connection('tenant')->table('exam_sessions')->where('id', $id)->first()], 201);
    }

    public function exams(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('exam_sessions')->orderByDesc('starts_at');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $profileId = $staff->profileId($request);
            $query->whereExists(function ($subquery) use ($profileId): void {
                $subquery->selectRaw('1')->from('staff_class_assignments as sca')
                    ->whereColumn('sca.academic_class_id', 'exam_sessions.academic_class_id')
                    ->where('sca.staff_profile_id', $profileId)->where('sca.status', 'active')
                    ->where(function ($scope): void {
                        $scope->whereColumn('sca.subject_id', 'exam_sessions.subject_id')
                            ->orWhere(function ($homeroom): void {
                                $homeroom->whereNull('sca.subject_id')->where('sca.assignment_type', 'homeroom');
                            });
                    });
            });
        }
        if ($request->filled('class_id')) $query->where('academic_class_id', (int) $request->query('class_id'));
        return response()->json($query->paginate(50));
    }

    public function publishExam(Request $request, int $examId, StaffAuthorization $staff, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $exam = DB::connection('tenant')->table('exam_sessions')->where('id', $examId)->where('status', 'draft')->first();
        abort_if(!$exam, 404, 'Draft exam not found.');
        $staff->assertCanTeach($request, (int) $exam->academic_class_id, (int) $exam->subject_id);
        $updated = DB::connection('tenant')->table('exam_sessions')->where('id', $examId)->where('status', 'draft')->update(['status' => 'published', 'updated_at' => now()]);
        abort_if(!$updated, 409, 'Exam state changed.');
        $audit->record('school.learning.exam_published', $request->user()->id, $context->id(), 'exam_sessions', (string) $examId, [], $request);
        return response()->json(['message' => 'Exam published.']);
    }

    public function startExam(Request $request, int $examId): JsonResponse
    {
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $exam = DB::connection('tenant')->table('exam_sessions')->where('id', $examId)->where('status', 'published')->first();
        abort_if(!$exam, 404, 'Published exam not found.');
        abort_unless(DB::connection('tenant')->table('student_enrollments')->where('student_id', $account->student_id)
            ->where('academic_class_id', $exam->academic_class_id)->where('enrollment_status', 'active')->exists(), 403, 'Student is not enrolled in this exam class.');
        abort_unless(now()->between($exam->starts_at, $exam->ends_at), 409, 'Exam is outside its available time window.');

        $attempt = DB::connection('tenant')->transaction(function () use ($exam, $account): object {
            $existing = DB::connection('tenant')->table('exam_attempts')->where('exam_session_id', $exam->id)->where('student_id', $account->student_id)->lockForUpdate()->first();
            if ($existing) return $existing;
            $started = now();
            $windowEnd = now()->addMinutes((int) $exam->duration_minutes);
            $examEnd = \Illuminate\Support\Carbon::parse($exam->ends_at);
            $expires = $windowEnd->lessThan($examEnd) ? $windowEnd : $examEnd;
            $id = DB::connection('tenant')->table('exam_attempts')->insertGetId([
                'exam_session_id' => $exam->id, 'student_id' => $account->student_id,
                'started_at' => $started, 'expires_at' => $expires, 'status' => 'in_progress',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return DB::connection('tenant')->table('exam_attempts')->where('id', $id)->first();
        });
        if ($attempt->status === 'in_progress' && now()->greaterThan($attempt->expires_at)) {
            DB::connection('tenant')->table('exam_attempts')->where('id', $attempt->id)->update(['status' => 'expired', 'updated_at' => now()]);
            abort(409, 'Exam attempt has expired.');
        }
        abort_if($attempt->status !== 'in_progress', 409, 'Exam attempt is already submitted.');
        $questions = DB::connection('tenant')->table('exam_session_questions')->where('exam_session_id', $examId)
            ->orderBy('display_order')->get(['id', 'display_order', 'question_type', 'snapshot_prompt', 'snapshot_options', 'points']);
        return response()->json(['attempt' => $attempt, 'questions' => $questions]);
    }

    public function answerExam(Request $request, int $attemptId): JsonResponse
    {
        $data = $request->validate([
            'exam_session_question_id' => ['required', 'integer', 'exists:tenant.exam_session_questions,id'],
            'selected_option' => ['nullable', 'string', 'max:12'],
            'answer_text' => ['nullable', 'string', 'max:20000'],
        ]);
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $attempt = DB::connection('tenant')->table('exam_attempts')->where('id', $attemptId)->where('student_id', $account->student_id)->first();
        abort_if(!$attempt || $attempt->status !== 'in_progress' || now()->greaterThan($attempt->expires_at), 409, 'Exam attempt is unavailable or expired.');
        $question = DB::connection('tenant')->table('exam_session_questions')->where('id', $data['exam_session_question_id'])->where('exam_session_id', $attempt->exam_session_id)->first();
        abort_if(!$question, 404, 'Question does not belong to this exam attempt.');
        $options = json_decode($question->snapshot_options, true) ?: [];
        if ($question->question_type === 'essay') {
            abort_unless(!empty($data['answer_text']) && empty($data['selected_option']), 422, 'Essay questions require answer_text only.');
        } else {
            abort_unless(!empty($data['selected_option']) && empty($data['answer_text']), 422, 'Objective questions require selected_option only.');
        }
        if ($data['selected_option'] !== null) {
            abort_unless(collect($options)->contains(fn ($option) => $option['option_key'] === $data['selected_option']), 422, 'Selected option is not valid for this question.');
        }
        DB::connection('tenant')->table('exam_answers')->updateOrInsert(
            ['exam_attempt_id' => $attemptId, 'exam_session_question_id' => $question->id],
            ['selected_option' => $data['selected_option'] ?? null, 'answer_text' => $data['answer_text'] ?? null, 'updated_at' => now(), 'created_at' => now()]
        );
        return response()->json(['message' => 'Answer saved.']);
    }

    public function submitExam(Request $request, int $attemptId): JsonResponse
    {
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $score = DB::connection('tenant')->transaction(function () use ($attemptId, $account): float {
            $attempt = DB::connection('tenant')->table('exam_attempts')->where('id', $attemptId)->where('student_id', $account->student_id)->lockForUpdate()->first();
            abort_if(!$attempt || $attempt->status !== 'in_progress', 409, 'Exam attempt is not active.');
            $questions = DB::connection('tenant')->table('exam_session_questions')->where('exam_session_id', $attempt->exam_session_id)->get();
            $total = 0.0;
            foreach ($questions as $question) {
                $answer = DB::connection('tenant')->table('exam_answers')->where('exam_attempt_id', $attemptId)->where('exam_session_question_id', $question->id)->first();
                if (!$answer) {
                    $objective = $question->correct_answer_snapshot !== null;
                    DB::connection('tenant')->table('exam_answers')->insert([
                        'exam_attempt_id' => $attemptId, 'exam_session_question_id' => $question->id,
                        'is_correct' => $objective ? false : null, 'score' => $objective ? 0 : null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    continue;
                }
                if ($question->correct_answer_snapshot !== null) {
                    $correct = $answer->selected_option === $question->correct_answer_snapshot;
                    $earned = $correct ? (float) $question->points : 0.0;
                    DB::connection('tenant')->table('exam_answers')->where('id', $answer->id)->update(['is_correct' => $correct, 'score' => $earned, 'updated_at' => now()]);
                    $total += $earned;
                }
            }
            $pendingEssays = DB::connection('tenant')->table('exam_answers')
                ->join('exam_session_questions', 'exam_session_questions.id', '=', 'exam_answers.exam_session_question_id')
                ->where('exam_answers.exam_attempt_id', $attemptId)
                ->where('exam_session_questions.question_type', 'essay')
                ->whereNull('exam_answers.score')->exists();
            DB::connection('tenant')->table('exam_attempts')->where('id', $attemptId)->update([
                'status' => $pendingEssays ? 'submitted' : 'graded',
                'submitted_at' => now(), 'total_score' => $total, 'updated_at' => now(),
            ]);
            return $total;
        });
        return response()->json(['message' => 'Exam submitted.', 'objective_score' => $score]);
    }



    public function gradeEssayAnswer(Request $request, int $answerId, StaffAuthorization $staff, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate(['score' => ['required', 'numeric', 'min:0'], 'feedback' => ['nullable', 'string', 'max:5000']]);
        $answer = DB::connection('tenant')->table('exam_answers')->where('id', $answerId)->first();
        abort_if(!$answer, 404, 'Exam answer not found.');
        $question = DB::connection('tenant')->table('exam_session_questions')->where('id', $answer->exam_session_question_id)->first();
        abort_unless($question && $question->question_type === 'essay', 422, 'Only essay answers require manual grading.');
        abort_if((float) $data['score'] > (float) $question->points, 422, 'Score exceeds question points.');
        $attempt = DB::connection('tenant')->table('exam_attempts')->where('id', $answer->exam_attempt_id)->first();
        abort_unless(in_array($attempt->status, ['submitted', 'graded'], true), 409, 'Exam attempt must be submitted before essay grading.');
        $exam = DB::connection('tenant')->table('exam_sessions')->where('id', $attempt->exam_session_id)->first();
        $staff->assertCanTeach($request, (int) $exam->academic_class_id, (int) $exam->subject_id);

        DB::connection('tenant')->transaction(function () use ($answer, $data, $attempt, $request): void {
            DB::connection('tenant')->table('exam_answers')->where('id', $answer->id)->update([
                'score' => $data['score'], 'is_correct' => null,
                'feedback' => $data['feedback'] ?? null, 'graded_by' => $request->user()->id,
                'graded_at' => now(), 'updated_at' => now(),
            ]);
            $total = (float) DB::connection('tenant')->table('exam_answers')->where('exam_attempt_id', $attempt->id)->sum('score');
            $pendingEssays = DB::connection('tenant')->table('exam_answers')
                ->join('exam_session_questions', 'exam_session_questions.id', '=', 'exam_answers.exam_session_question_id')
                ->where('exam_answers.exam_attempt_id', $attempt->id)
                ->where('exam_session_questions.question_type', 'essay')
                ->whereNull('exam_answers.score')->exists();
            DB::connection('tenant')->table('exam_attempts')->where('id', $attempt->id)->update([
                'total_score' => $total, 'status' => $pendingEssays ? 'submitted' : 'graded', 'updated_at' => now(),
            ]);
        });
        $audit->record('school.learning.exam_essay_graded', $request->user()->id, $context->id(), 'exam_answers', (string) $answerId, ['score' => $data['score']], $request);
        return response()->json(['message' => 'Essay answer graded.']);
    }

    public function createRemedial(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'],
            'semester_id' => ['required', 'integer', 'exists:tenant.semesters,id'],
            'reason' => ['required', 'string', 'max:180'], 'intervention_plan' => ['required', 'string', 'max:5000'],
            'scheduled_on' => ['nullable', 'date'],
        ]);
        $this->assertCanManageStudentSubject($request, $staff, $context, (int) $data['student_id'], (int) $data['subject_id']);
        $id = DB::connection('tenant')->table('student_remedial_records')->insertGetId($data + [
            'status' => 'planned', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.learning.remedial_created', $request->user()->id, $context->id(), 'student_remedial_records', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_remedial_records')->where('id', $id)->first()], 201);
    }

    public function createEnrichment(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant.subjects,id'],
            'activity' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:5000'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $this->assertCanManageStudentSubject($request, $staff, $context, (int) $data['student_id'], (int) $data['subject_id']);
        $id = DB::connection('tenant')->table('student_enrichment_records')->insertGetId($data + [
            'status' => 'planned', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.learning.enrichment_created', $request->user()->id, $context->id(), 'student_enrichment_records', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_enrichment_records')->where('id', $id)->first()], 201);
    }

    public function pklPlacements(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('pkl_placements')
            ->join('students', 'students.id', '=', 'pkl_placements.student_id')
            ->select('pkl_placements.*', 'students.student_number', 'students.full_name')
            ->orderByDesc('pkl_placements.starts_on');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $this->restrictStudentRowsToAssignedClasses($query, $request, $staff, $context, 'pkl_placements.student_id');
        }
        if ($request->filled('status')) $query->where('pkl_placements.status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createPklPlacement(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'company_name' => ['required', 'string', 'max:180'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'supervisor_name' => ['nullable', 'string', 'max:180'],
            'supervisor_phone' => ['nullable', 'string', 'max:40'],
        ]);
        $this->assertCanManageStudent($request, $staff, $context, (int) $data['student_id']);
        $id = DB::connection('tenant')->table('pkl_placements')->insertGetId($data + [
            'status' => 'planned', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.vocational.pkl_placement_created', $request->user()->id, $context->id(), 'pkl_placements', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('pkl_placements')->where('id', $id)->first()], 201);
    }

    public function evaluatePkl(Request $request, int $placementId, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'evaluator_type' => ['required', 'in:school,industry'],
            'competency' => ['required', 'string', 'max:160'],
            'score' => ['required', 'numeric', 'min:0', 'max:100'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);
        $placement = DB::connection('tenant')->table('pkl_placements')->where('id', $placementId)->first();
        abort_if(!$placement, 404, 'PKL placement not found.');
        $this->assertCanManageStudent($request, $staff, $context, (int) $placement->student_id);
        $id = DB::connection('tenant')->table('pkl_evaluations')->insertGetId($data + [
            'pkl_placement_id' => $placementId, 'evaluated_by' => $request->user()->id,
            'evaluated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.vocational.pkl_evaluated', $request->user()->id, $context->id(), 'pkl_evaluations', (string) $id, ['placement_id' => $placementId, 'score' => $data['score']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('pkl_evaluations')->where('id', $id)->first()], 201);
    }

    public function createUkkAssessment(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'study_program_id' => ['nullable', 'integer', 'exists:tenant.study_programs,id'],
            'assessment_name' => ['required', 'string', 'max:180'],
            'scheme' => ['nullable', 'string', 'max:80'],
            'assessed_on' => ['required', 'date'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'result' => ['sometimes', 'in:pending,competent,not_competent'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->assertCanManageStudent($request, $staff, $context, (int) $data['student_id']);
        $id = DB::connection('tenant')->table('ukk_assessments')->insertGetId($data + [
            'result' => $data['result'] ?? 'pending', 'assessed_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.vocational.ukk_assessment_created', $request->user()->id, $context->id(), 'ukk_assessments', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('ukk_assessments')->where('id', $id)->first()], 201);
    }

    public function portfolioItems(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('student_portfolio_items')
            ->join('students', 'students.id', '=', 'student_portfolio_items.student_id')
            ->select('student_portfolio_items.*', 'students.student_number', 'students.full_name')
            ->orderByDesc('student_portfolio_items.id');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $this->restrictStudentRowsToAssignedClasses($query, $request, $staff, $context, 'student_portfolio_items.student_id');
        }
        if ($request->filled('student_id')) $query->where('student_portfolio_items.student_id', (int) $request->query('student_id'));
        return response()->json($query->paginate(50));
    }

    public function createPortfolioItem(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'artifact_key' => ['nullable', 'string', 'max:500'],
            'artifact_url' => ['nullable', 'url', 'max:500'],
            'visibility' => ['sometimes', 'in:private,school,public'],
        ]);
        abort_unless(!empty($data['artifact_key']) || !empty($data['artifact_url']) || !empty($data['description']), 422, 'Portfolio item needs a description or artifact reference.');
        $this->assertCanManageStudent($request, $staff, $context, (int) $data['student_id']);
        $id = DB::connection('tenant')->table('student_portfolio_items')->insertGetId($data + [
            'visibility' => $data['visibility'] ?? 'private', 'review_status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.vocational.portfolio_item_created', $request->user()->id, $context->id(), 'student_portfolio_items', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_portfolio_items')->where('id', $id)->first()], 201);
    }

    public function reviewPortfolioItem(Request $request, int $itemId, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);
        $item = DB::connection('tenant')->table('student_portfolio_items')->where('id', $itemId)->first();
        abort_if(!$item, 404, 'Portfolio item not found.');
        $this->assertCanManageStudent($request, $staff, $context, (int) $item->student_id);
        $updated = DB::connection('tenant')->table('student_portfolio_items')->where('id', $itemId)->where('review_status', 'pending')->update([
            'review_status' => $data['decision'], 'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Pending portfolio item not found.');
        $audit->record('school.vocational.portfolio_item_reviewed', $request->user()->id, $context->id(), 'student_portfolio_items', (string) $itemId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Portfolio item reviewed.']);
    }

    public function certifications(Request $request, StaffAuthorization $staff, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('student_certifications')
            ->join('students', 'students.id', '=', 'student_certifications.student_id')
            ->select('student_certifications.*', 'students.student_number', 'students.full_name')
            ->orderByDesc('student_certifications.issued_on');
        if (!$staff->isSchoolAdministrator($request, $context->id())) {
            $this->restrictStudentRowsToAssignedClasses($query, $request, $staff, $context, 'student_certifications.student_id');
        }
        if ($request->filled('student_id')) $query->where('student_certifications.student_id', (int) $request->query('student_id'));
        return response()->json($query->paginate(50));
    }

    public function createCertification(Request $request, StaffAuthorization $staff, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'certification_name' => ['required', 'string', 'max:180'],
            'issuing_body' => ['nullable', 'string', 'max:180'],
            'certificate_number' => ['nullable', 'string', 'max:100'],
            'issued_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'verification_url' => ['nullable', 'url', 'max:500'],
        ]);
        $this->assertCanManageStudent($request, $staff, $context, (int) $data['student_id']);
        $id = DB::connection('tenant')->table('student_certifications')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.vocational.certification_created', $request->user()->id, $context->id(), 'student_certifications', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_certifications')->where('id', $id)->first()], 201);
    }


    public function studentAssignments(Request $request): JsonResponse
    {
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $classIds = DB::connection('tenant')->table('student_enrollments')->where('student_id', $account->student_id)
            ->where('enrollment_status', 'active')->pluck('academic_class_id');
        $rows = DB::connection('tenant')->table('learning_assignments')
            ->leftJoin('assignment_submissions', function ($join) use ($account): void {
                $join->on('assignment_submissions.assignment_id', '=', 'learning_assignments.id')
                    ->where('assignment_submissions.student_id', '=', $account->student_id);
            })
            ->whereIn('learning_assignments.academic_class_id', $classIds)
            ->where('learning_assignments.status', 'published')
            ->select('learning_assignments.*', 'assignment_submissions.status as submission_status', 'assignment_submissions.score', 'assignment_submissions.feedback')
            ->orderByDesc('learning_assignments.due_at')->paginate(50);
        return response()->json($rows);
    }

    public function studentExams(Request $request): JsonResponse
    {
        $account = DB::connection('tenant')->table('student_user_accounts')->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        $classIds = DB::connection('tenant')->table('student_enrollments')->where('student_id', $account->student_id)
            ->where('enrollment_status', 'active')->pluck('academic_class_id');
        $rows = DB::connection('tenant')->table('exam_sessions')
            ->leftJoin('exam_attempts', function ($join) use ($account): void {
                $join->on('exam_attempts.exam_session_id', '=', 'exam_sessions.id')
                    ->where('exam_attempts.student_id', '=', $account->student_id);
            })
            ->whereIn('exam_sessions.academic_class_id', $classIds)
            ->where('exam_sessions.status', 'published')
            ->select('exam_sessions.id', 'exam_sessions.title', 'exam_sessions.subject_id', 'exam_sessions.starts_at',
                'exam_sessions.ends_at', 'exam_sessions.duration_minutes', 'exam_attempts.status as attempt_status',
                'exam_attempts.expires_at', 'exam_attempts.total_score')
            ->orderBy('exam_sessions.starts_at')->paginate(50);
        return response()->json($rows);
    }


    private function assertCanManageStudent(Request $request, StaffAuthorization $staff, TenantContext $context, int $studentId): void
    {
        if ($staff->isSchoolAdministrator($request, $context->id())) return;
        $profileId = $staff->profileId($request);
        $authorized = $profileId && DB::connection('tenant')->table('student_enrollments')
            ->join('staff_class_assignments', function ($join) use ($profileId): void {
                $join->on('staff_class_assignments.academic_class_id', '=', 'student_enrollments.academic_class_id')
                    ->where('staff_class_assignments.staff_profile_id', '=', $profileId)
                    ->where('staff_class_assignments.status', '=', 'active');
            })
            ->where('student_enrollments.student_id', $studentId)
            ->where('student_enrollments.enrollment_status', 'active')
            ->exists();
        abort_unless($authorized, 403, 'No active class assignment for this student.');
    }


    private function restrictStudentRowsToAssignedClasses($query, Request $request, StaffAuthorization $staff, TenantContext $context, string $studentColumn): void
    {
        $profileId = $staff->profileId($request);
        if (!$profileId) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->whereExists(function ($subquery) use ($profileId, $studentColumn): void {
            $subquery->selectRaw('1')->from('student_enrollments as se')
                ->join('staff_class_assignments as sca', 'sca.academic_class_id', '=', 'se.academic_class_id')
                ->whereColumn('se.student_id', $studentColumn)
                ->where('se.enrollment_status', 'active')
                ->where('sca.staff_profile_id', $profileId)
                ->where('sca.status', 'active');
        });
    }

}

<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdmissionController extends Controller
{
    public function periods(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('admission_periods')->orderByDesc('opens_on')->paginate(30));
    }

    public function createPeriod(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'academic_year_id' => ['required', 'integer', 'exists:tenant.academic_years,id'],
            'study_program_id' => ['nullable', 'integer', 'exists:tenant.study_programs,id'],
            'opens_on' => ['required', 'date'],
            'closes_on' => ['required', 'date', 'after_or_equal:opens_on'],
            'selection_method' => ['sometimes', 'in:manual,score,quota,affirmation'],
            'selection_configuration' => ['sometimes', 'array'],
        ]);

        $id = DB::connection('tenant')->table('admission_periods')->insertGetId([
            ...$data,
            'status' => 'draft',
            'selection_method' => $data['selection_method'] ?? 'manual',
            'selection_configuration' => json_encode($data['selection_configuration'] ?? [], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.admission.period_created', $request->user()->id, $context->id(), 'admission_periods', (string) $id, [], $request);

        return response()->json(['data' => DB::connection('tenant')->table('admission_periods')->where('id', $id)->first()], 201);
    }

    public function setPeriodStatus(Request $request, int $periodId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,closed']]);
        $period = DB::connection('tenant')->table('admission_periods')->where('id', $periodId)->first();
        abort_if(!$period, 404, 'Admission period not found.');
        if ($data['status'] === 'open') {
            abort_if(now()->toDateString() > $period->closes_on || now()->toDateString() < $period->opens_on, 422, 'Admission period is outside its configured date range.');
        }
        DB::connection('tenant')->table('admission_periods')->where('id', $periodId)->update(['status' => $data['status'], 'updated_at' => now()]);
        $audit->record('school.admission.period_status_changed', $request->user()->id, $context->id(), 'admission_periods', (string) $periodId, ['status' => $data['status']], $request);

        return response()->json(['message' => 'Admission period updated.']);
    }

    public function applications(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('admission_applications')
            ->join('admission_periods', 'admission_periods.id', '=', 'admission_applications.admission_period_id')
            ->select('admission_applications.*', 'admission_periods.name as period_name')
            ->orderByDesc('admission_applications.id');
        if ($request->filled('period_id')) {
            $query->where('admission_period_id', (int) $request->query('period_id'));
        }
        if ($request->filled('status')) {
            $query->where('admission_applications.status', $request->string('status')->toString());
        }
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function createApplication(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'admission_period_id' => ['required', 'integer', 'exists:tenant.admission_periods,id'],
            'registration_number' => ['required', 'string', 'max:60'],
            'applicant_name' => ['required', 'string', 'max:180'],
            'national_student_number' => ['nullable', 'string', 'max:30'],
            'origin_school' => ['nullable', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'application_data' => ['sometimes', 'array'],
        ]);

        $period = DB::connection('tenant')->table('admission_periods')->where('id', $data['admission_period_id'])->first();
        abort_if(!$period || $period->status !== 'open', 422, 'Admission period is not open.');

        try {
            $id = DB::connection('tenant')->table('admission_applications')->insertGetId([
                ...$data,
                'application_data' => json_encode($data['application_data'] ?? [], JSON_THROW_ON_ERROR),
                'status' => 'submitted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['registration_number' => ['Nomor pendaftaran sudah digunakan.']]);
            }
            throw $exception;
        }

        $audit->record('school.admission.application_created', $request->user()->id, $context->id(), 'admission_applications', (string) $id, ['period_id' => $period->id], $request);
        return response()->json(['data' => DB::connection('tenant')->table('admission_applications')->where('id', $id)->first()], 201);
    }

    public function reviewApplication(Request $request, int $applicationId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:under_review,accepted,waitlisted,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000'],
            'student_number' => ['required_if:decision,accepted', 'nullable', 'string', 'max:50'],
            'academic_class_id' => ['required_if:decision,accepted', 'nullable', 'integer', 'exists:tenant.academic_classes,id'],
        ]);

        $application = DB::connection('tenant')->table('admission_applications')->where('id', $applicationId)->first();
        abort_if(!$application, 404, 'Admission application not found.');
        abort_if(in_array($application->status, ['accepted', 'rejected'], true), 409, 'Final admission decision cannot be changed.');

        $period = DB::connection('tenant')->table('admission_periods')->where('id', $application->admission_period_id)->first();
        $studentId = $application->student_id;

        if ($data['decision'] === 'accepted') {
            abort_if($studentId !== null, 409, 'Applicant has already been converted to a student.');
            $class = DB::connection('tenant')->table('academic_classes')
                ->where('id', $data['academic_class_id'])
                ->where('academic_year_id', $period->academic_year_id)
                ->first();
            abort_if(!$class, 422, 'Selected class does not belong to the admission academic year.');

            $studentId = DB::connection('tenant')->transaction(function () use ($application, $data): int {
                $studentId = DB::connection('tenant')->table('students')->insertGetId([
                    'student_number' => $data['student_number'],
                    'national_student_number' => $application->national_student_number,
                    'full_name' => $application->applicant_name,
                    'phone' => $application->phone,
                    'email' => $application->email,
                    'status' => 'active',
                    'metadata' => '{}',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $period = DB::connection('tenant')->table('admission_periods')->where('id', $application->admission_period_id)->first();
                DB::connection('tenant')->table('student_enrollments')->insert([
                    'student_id' => $studentId,
                    'academic_year_id' => $period->academic_year_id,
                    'academic_class_id' => $data['academic_class_id'],
                    'enrollment_status' => 'active',
                    'enrolled_on' => now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                return $studentId;
            });
        }

        DB::connection('tenant')->table('admission_applications')->where('id', $applicationId)->update([
            'status' => $data['decision'],
            'student_id' => $studentId,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null,
            'updated_at' => now(),
        ]);

        $audit->record('school.admission.application_reviewed', $request->user()->id, $context->id(), 'admission_applications', (string) $applicationId, ['decision' => $data['decision'], 'student_id' => $studentId], $request);

        return response()->json(['message' => 'Admission decision saved.', 'student_id' => $studentId]);
    }
}

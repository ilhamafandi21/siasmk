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

final class StudentLifecycleController extends Controller
{
    public function createPromotion(Request $request, int $studentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'from_academic_year_id' => ['required', 'integer', 'exists:tenant.academic_years,id'],
            'to_academic_year_id' => ['required', 'integer', 'different:from_academic_year_id', 'exists:tenant.academic_years,id'],
            'target_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
        ]);
        abort_unless(DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $studentId)->exists(), 404, 'Student not found.');
        abort_unless(DB::connection('tenant')->table('academic_classes')->where('id', $data['target_class_id'])->where('academic_year_id', $data['to_academic_year_id'])->exists(), 422, 'Target class does not belong to the destination academic year.');
        abort_unless(DB::connection('tenant')->table('student_enrollments')->where('student_id', $studentId)->where('academic_year_id', $data['from_academic_year_id'])->where('enrollment_status', 'active')->exists(), 422, 'Student has no active enrollment in the source academic year.');

        try {
            $id = DB::connection('tenant')->table('student_promotion_cases')->insertGetId($data + [
                'student_id' => $studentId,
                'status' => 'pending_homeroom',
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') throw ValidationException::withMessages(['promotion' => ['Promotion case already exists for this academic year pair.']]);
            throw $exception;
        }
        $audit->record('school.student.promotion_created', $request->user()->id, $context->id(), 'student_promotion_cases', (string) $id, ['student_id' => $studentId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_promotion_cases')->where('id', $id)->first()], 201);
    }

    public function reviewPromotion(Request $request, int $caseId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:2000']]);
        $case = DB::connection('tenant')->table('student_promotion_cases')->where('id', $caseId)->first();
        abort_if(!$case, 404, 'Promotion case not found.');
        abort_if(in_array($case->status, ['approved', 'rejected'], true), 409, 'Promotion case is already final.');

        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        $step = match ($case->status) {
            'pending_homeroom' => ['role' => 'homeroom_teacher', 'next' => 'pending_vice_principal', 'by' => 'homeroom_reviewed_by', 'at' => 'homeroom_reviewed_at', 'note' => 'homeroom_note'],
            'pending_vice_principal' => ['role' => 'vice_principal_curriculum', 'next' => 'pending_principal', 'by' => 'vice_principal_reviewed_by', 'at' => 'vice_principal_reviewed_at', 'note' => 'vice_principal_note'],
            'pending_principal' => ['role' => 'principal', 'next' => 'approved', 'by' => 'principal_reviewed_by', 'at' => 'principal_reviewed_at', 'note' => 'principal_note'],
            default => null,
        };
        abort_unless($step && in_array($step['role'], $roles, true), 403, 'Approval must follow Homeroom Teacher, Vice Principal Curriculum, then Principal.');

        $nextStatus = $data['decision'] === 'rejected' ? 'rejected' : $step['next'];
        DB::connection('tenant')->transaction(function () use ($case, $step, $data, $request, $nextStatus): void {
            DB::connection('tenant')->table('student_promotion_cases')->where('id', $case->id)->update([
                'status' => $nextStatus,
                $step['by'] => $request->user()->id,
                $step['at'] => now(),
                $step['note'] => $data['note'] ?? null,
                'updated_at' => now(),
            ]);
            if ($nextStatus === 'approved') {
                $alreadyEnrolled = DB::connection('tenant')->table('student_enrollments')->where('student_id', $case->student_id)->where('academic_year_id', $case->to_academic_year_id)->exists();
                abort_if($alreadyEnrolled, 409, 'Student already has an enrollment in the destination year.');
                DB::connection('tenant')->table('student_enrollments')->where('student_id', $case->student_id)->where('academic_year_id', $case->from_academic_year_id)->where('enrollment_status', 'active')->update([
                    'enrollment_status' => 'promoted', 'ended_on' => now()->toDateString(), 'updated_at' => now(),
                ]);
                DB::connection('tenant')->table('student_enrollments')->insert([
                    'student_id' => $case->student_id, 'academic_year_id' => $case->to_academic_year_id,
                    'academic_class_id' => $case->target_class_id, 'enrollment_status' => 'active',
                    'enrolled_on' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $audit->record('school.student.promotion_reviewed', $request->user()->id, $context->id(), 'student_promotion_cases', (string) $caseId, ['decision' => $data['decision'], 'step' => $case->status], $request);
        return response()->json(['message' => 'Promotion review saved.', 'status' => $nextStatus]);
    }

    public function transfers(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('student_transfer_records')
            ->join('students', 'students.id', '=', 'student_transfer_records.student_id')
            ->select('student_transfer_records.*', 'students.student_number', 'students.full_name')
            ->orderByDesc('student_transfer_records.id');
        if ($request->filled('status')) $query->where('student_transfer_records.status', $request->string('status')->toString());
        return response()->json($query->paginate(30));
    }

    public function createTransfer(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'transfer_direction' => ['required', 'in:incoming,outgoing'],
            'other_school_name' => ['required', 'string', 'max:180'],
            'other_school_npsn' => ['nullable', 'string', 'max:20'],
            'academic_year_id' => ['required_if:transfer_direction,incoming', 'nullable', 'integer', 'exists:tenant.academic_years,id'],
            'academic_class_id' => ['required_if:transfer_direction,incoming', 'nullable', 'integer', 'exists:tenant.academic_classes,id'],
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        if (($data['transfer_direction'] ?? null) === 'incoming') {
            abort_unless(DB::connection('tenant')->table('academic_classes')->where('id', $data['academic_class_id'])->where('academic_year_id', $data['academic_year_id'])->exists(), 422, 'Target class does not belong to the selected academic year.');
        }
        $id = DB::connection('tenant')->table('student_transfer_records')->insertGetId($data + [
            'status' => 'pending', 'requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.student.transfer_requested', $request->user()->id, $context->id(), 'student_transfer_records', (string) $id, ['student_id' => $data['student_id'], 'direction' => $data['transfer_direction']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_transfer_records')->where('id', $id)->first()], 201);
    }

    public function reviewTransfer(Request $request, int $transferId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['nullable', 'string', 'max:2000']]);
        $transfer = DB::connection('tenant')->table('student_transfer_records')->where('id', $transferId)->where('status', 'pending')->first();
        abort_if(!$transfer, 404, 'Pending transfer not found.');
        DB::connection('tenant')->transaction(function () use ($transfer, $data, $request): void {
            DB::connection('tenant')->table('student_transfer_records')->where('id', $transfer->id)->update([
                'status' => $data['decision'] === 'approved' ? 'completed' : 'rejected',
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null, 'updated_at' => now(),
            ]);
            if ($data['decision'] === 'approved' && $transfer->transfer_direction === 'outgoing') {
                DB::connection('tenant')->table('students')->where('id', $transfer->student_id)->update(['status' => 'transferred', 'updated_at' => now()]);
                DB::connection('tenant')->table('student_enrollments')->where('student_id', $transfer->student_id)->where('enrollment_status', 'active')->update(['enrollment_status' => 'transferred', 'ended_on' => $transfer->effective_date, 'updated_at' => now()]);
            } elseif ($data['decision'] === 'approved' && $transfer->transfer_direction === 'incoming') {
                DB::connection('tenant')->table('students')->where('id', $transfer->student_id)->update(['status' => 'active', 'updated_at' => now()]);
                DB::connection('tenant')->table('student_enrollments')->insert([
                    'student_id' => $transfer->student_id, 'academic_year_id' => $transfer->academic_year_id,
                    'academic_class_id' => $transfer->academic_class_id, 'enrollment_status' => 'active',
                    'enrolled_on' => $transfer->effective_date, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $audit->record('school.student.transfer_reviewed', $request->user()->id, $context->id(), 'student_transfer_records', (string) $transferId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Transfer review saved.']);
    }

    public function graduationRecords(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('graduation_records')
            ->join('students', 'students.id', '=', 'graduation_records.student_id')
            ->join('academic_years', 'academic_years.id', '=', 'graduation_records.academic_year_id')
            ->select('graduation_records.*', 'students.student_number', 'students.full_name', 'academic_years.name as academic_year')
            ->orderBy('students.full_name');
        if ($request->filled('decision')) $query->where('graduation_records.decision', $request->string('decision')->toString());
        return response()->json($query->paginate(50));
    }

    public function createGraduationRecord(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'academic_year_id' => ['required', 'integer', 'exists:tenant.academic_years,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $id = DB::connection('tenant')->table('graduation_records')->insertGetId($data + ['decision' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.student.graduation_proposed', $request->user()->id, $context->id(), 'graduation_records', (string) $id, ['student_id' => $data['student_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('graduation_records')->where('id', $id)->first()], 201);
    }

    public function approveGraduation(Request $request, int $recordId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'graduated_on' => ['required_if:decision,approved', 'nullable', 'date'],
            'certificate_number' => ['nullable', 'string', 'max:80'],
        ]);
        $record = DB::connection('tenant')->table('graduation_records')->where('id', $recordId)->where('decision', 'pending')->first();
        abort_if(!$record, 404, 'Pending graduation record not found.');
        DB::connection('tenant')->transaction(function () use ($record, $data, $request): void {
            DB::connection('tenant')->table('graduation_records')->where('id', $record->id)->update([
                'decision' => $data['decision'], 'graduated_on' => $data['graduated_on'] ?? null,
                'certificate_number' => $data['certificate_number'] ?? null, 'approved_by' => $request->user()->id,
                'approved_at' => now(), 'updated_at' => now(),
            ]);
            if ($data['decision'] === 'approved') {
                DB::connection('tenant')->table('students')->where('id', $record->student_id)->update(['status' => 'graduated', 'updated_at' => now()]);
                DB::connection('tenant')->table('student_enrollments')->where('student_id', $record->student_id)->where('academic_year_id', $record->academic_year_id)->where('enrollment_status', 'active')->update(['enrollment_status' => 'graduated', 'ended_on' => $data['graduated_on'], 'updated_at' => now()]);
            }
        });
        $audit->record('school.student.graduation_reviewed', $request->user()->id, $context->id(), 'graduation_records', (string) $recordId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Graduation decision saved.']);
    }
}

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

final class PeopleController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('students')->whereNull('deleted_at')->orderBy('full_name');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('full_name', 'ilike', $term)->orWhere('student_number', 'ilike', $term)->orWhere('national_student_number', 'ilike', $term));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function createStudent(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_number' => ['required', 'string', 'max:50'],
            'national_student_number' => ['nullable', 'string', 'max:30'],
            'full_name' => ['required', 'string', 'max:180'],
            'gender' => ['nullable', 'in:male,female'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'religion' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:applicant,active,transferred,graduated,withdrawn'],
        ]);

        $this->assertStudentNumbersAvailable($data);
        $id = DB::connection('tenant')->table('students')->insertGetId($data + [
            'status' => $data['status'] ?? 'applicant',
            'metadata' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.student.created', $request->user()->id, $context->id(), 'students', (string) $id, ['student_number' => $data['student_number']], $request);

        return response()->json(['data' => DB::connection('tenant')->table('students')->where('id', $id)->first()], 201);
    }

    public function showStudent(int $id): JsonResponse
    {
        $student = DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $id)->first();
        abort_if(!$student, 404, 'Student not found.');

        $student->guardians = DB::connection('tenant')->table('student_guardians')
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->where('student_guardians.student_id', $id)
            ->select('guardians.id', 'guardians.full_name', 'guardians.phone', 'guardians.email', 'student_guardians.relationship', 'student_guardians.is_primary', 'student_guardians.portal_access_enabled')
            ->get();

        $student->enrollments = DB::connection('tenant')->table('student_enrollments')
            ->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->leftJoin('academic_classes', 'academic_classes.id', '=', 'student_enrollments.academic_class_id')
            ->where('student_enrollments.student_id', $id)
            ->select('student_enrollments.*', 'academic_years.name as academic_year', 'academic_classes.name as class_name')
            ->orderByDesc('academic_years.starts_on')
            ->get();

        return response()->json(['data' => $student]);
    }

    public function updateStudent(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $query = DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $id);
        abort_if(!$query->exists(), 404, 'Student not found.');

        $data = $request->validate([
            'student_number' => ['sometimes', 'required', 'string', 'max:50'],
            'national_student_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'full_name' => ['sometimes', 'required', 'string', 'max:180'],
            'gender' => ['sometimes', 'nullable', 'in:male,female'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:120'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:40'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($data === []) {
            throw ValidationException::withMessages(['data' => ['No update fields supplied.']]);
        }
        $this->assertStudentNumbersAvailable($data, $id);
        $data['updated_at'] = now();
        $query->update($data);

        $audit->record('school.student.updated', $request->user()->id, $context->id(), 'students', (string) $id, ['fields' => array_keys($data)], $request);

        return response()->json(['data' => DB::connection('tenant')->table('students')->where('id', $id)->first()]);
    }

    public function enrollStudent(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:tenant.academic_years,id'],
            'academic_class_id' => ['nullable', 'integer', 'exists:tenant.academic_classes,id'],
            'enrolled_on' => ['nullable', 'date'],
        ]);

        $student = DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $id)->first();
        abort_if(!$student, 404, 'Student not found.');

        if (!empty($data['academic_class_id'])) {
            $classMatchesYear = DB::connection('tenant')->table('academic_classes')
                ->where('id', $data['academic_class_id'])
                ->where('academic_year_id', $data['academic_year_id'])
                ->exists();
            if (!$classMatchesYear) {
                throw ValidationException::withMessages(['academic_class_id' => ['Kelas tidak terdaftar pada tahun ajaran yang dipilih.']]);
            }
        }

        try {
            $enrollmentId = DB::connection('tenant')->table('student_enrollments')->insertGetId($data + [
                'student_id' => $id,
                'enrollment_status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['academic_year_id' => ['Siswa sudah memiliki riwayat registrasi pada tahun ajaran ini.']]);
            }
            throw $exception;
        }

        DB::connection('tenant')->table('students')->where('id', $id)->update(['status' => 'active', 'updated_at' => now()]);
        $audit->record('school.student.enrolled', $request->user()->id, $context->id(), 'student_enrollments', (string) $enrollmentId, ['student_id' => $id, 'academic_year_id' => $data['academic_year_id']], $request);

        return response()->json(['data' => DB::connection('tenant')->table('student_enrollments')->where('id', $enrollmentId)->first()], 201);
    }

    public function staff(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('staff_profiles')->orderBy('full_name');
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('full_name', 'ilike', $term)->orWhere('employee_number', 'ilike', $term));
        }
        if ($request->filled('staff_type')) {
            $query->where('staff_type', $request->string('staff_type')->toString());
        }
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function createStaff(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:180'],
            'staff_type' => ['required', 'in:teacher,administrative,support'],
            'employment_status' => ['sometimes', 'in:active,leave,inactive'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'joined_on' => ['nullable', 'date'],
        ]);

        try {
            $id = DB::connection('tenant')->table('staff_profiles')->insertGetId($data + [
                'employment_status' => $data['employment_status'] ?? 'active',
                'metadata' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['employee_number' => ['Nomor pegawai sudah digunakan.']]);
            }
            throw $exception;
        }

        $audit->record('school.staff.created', $request->user()->id, $context->id(), 'staff_profiles', (string) $id, ['employee_number' => $data['employee_number']], $request);

        return response()->json(['data' => DB::connection('tenant')->table('staff_profiles')->where('id', $id)->first()], 201);
    }

    public function linkGuardian(Request $request, int $studentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:180'],
            'national_identity_number' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'relationship' => ['required', 'in:father,mother,guardian,other'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_emergency_contact' => ['sometimes', 'boolean'],
            'portal_access_enabled' => ['sometimes', 'boolean'],
        ]);

        abort_unless(DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $studentId)->exists(), 404, 'Student not found.');

        $guardianId = DB::connection('tenant')->table('guardians')->insertGetId([
            'full_name' => $data['full_name'],
            'national_identity_number' => $data['national_identity_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $linkId = DB::connection('tenant')->table('student_guardians')->insertGetId([
            'student_id' => $studentId,
            'guardian_id' => $guardianId,
            'relationship' => $data['relationship'],
            'is_primary' => $data['is_primary'] ?? false,
            'is_emergency_contact' => $data['is_emergency_contact'] ?? false,
            'portal_access_enabled' => $data['portal_access_enabled'] ?? false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.student.guardian_linked', $request->user()->id, $context->id(), 'student_guardians', (string) $linkId, ['student_id' => $studentId, 'guardian_id' => $guardianId], $request);

        return response()->json(['data' => ['id' => $linkId, 'guardian_id' => $guardianId]], 201);
    }

    private function assertStudentNumbersAvailable(array $data, ?int $ignoreId = null): void
    {
        foreach (['student_number', 'national_student_number'] as $field) {
            if (!isset($data[$field])) {
                continue;
            }
            $query = DB::connection('tenant')->table('students')->where($field, $data[$field]);
            if ($ignoreId) {
                $query->where('id', '<>', $ignoreId);
            }
            if ($query->exists()) {
                throw ValidationException::withMessages([$field => ['Nomor sudah digunakan.']]);
            }
        }
    }
}

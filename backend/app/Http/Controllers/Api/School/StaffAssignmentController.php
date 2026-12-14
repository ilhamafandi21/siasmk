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

final class StaffAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('staff_class_assignments')
            ->join('staff_profiles', 'staff_profiles.id', '=', 'staff_class_assignments.staff_profile_id')
            ->join('academic_classes', 'academic_classes.id', '=', 'staff_class_assignments.academic_class_id')
            ->join('academic_years', 'academic_years.id', '=', 'staff_class_assignments.academic_year_id')
            ->leftJoin('subjects', 'subjects.id', '=', 'staff_class_assignments.subject_id')
            ->select('staff_class_assignments.*', 'staff_profiles.full_name as staff_name', 'academic_classes.name as class_name', 'academic_years.name as academic_year', 'subjects.name as subject_name')
            ->orderBy('staff_profiles.full_name');
        if ($request->filled('staff_profile_id')) $query->where('staff_class_assignments.staff_profile_id', (int) $request->query('staff_profile_id'));
        if ($request->filled('academic_year_id')) $query->where('staff_class_assignments.academic_year_id', (int) $request->query('academic_year_id'));
        return response()->json($query->paginate(50));
    }

    public function create(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['required', 'integer', 'exists:tenant.staff_profiles,id'],
            'academic_year_id' => ['required', 'integer', 'exists:tenant.academic_years,id'],
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'subject_id' => ['nullable', 'integer', 'exists:tenant.subjects,id'],
            'assignment_type' => ['required', 'in:subject,homeroom,practical,pkl'],
        ]);

        $classMatches = DB::connection('tenant')->table('academic_classes')->where('id', $data['academic_class_id'])->where('academic_year_id', $data['academic_year_id'])->exists();
        abort_unless($classMatches, 422, 'Class does not belong to the selected academic year.');
        $staff = DB::connection('tenant')->table('staff_profiles')->where('id', $data['staff_profile_id'])->where('employment_status', 'active')->where('staff_type', 'teacher')->first();
        abort_unless($staff, 422, 'An active teacher profile is required.');
        if ($data['assignment_type'] === 'subject' && empty($data['subject_id'])) {
            throw ValidationException::withMessages(['subject_id' => ['Subject is required for subject assignments.']]);
        }
        if ($data['assignment_type'] === 'homeroom') {
            $alreadyAssigned = DB::connection('tenant')->table('staff_class_assignments')
                ->where('academic_year_id', $data['academic_year_id'])
                ->where('academic_class_id', $data['academic_class_id'])
                ->where('assignment_type', 'homeroom')
                ->where('status', 'active')->exists();
            abort_if($alreadyAssigned, 409, 'This class already has an active homeroom teacher.');
            $data['subject_id'] = null;
        }

        try {
            $id = DB::connection('tenant')->table('staff_class_assignments')->insertGetId($data + [
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['assignment' => ['Assignment already exists.']]);
            }
            throw $exception;
        }

        $audit->record('school.staff.assignment_created', $request->user()->id, $context->id(), 'staff_class_assignments', (string) $id, ['staff_profile_id' => $data['staff_profile_id'], 'class_id' => $data['academic_class_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('staff_class_assignments')->where('id', $id)->first()], 201);
    }

    public function deactivate(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('staff_class_assignments')->where('id', $id)->where('status', 'active')->update(['status' => 'inactive', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Active assignment not found.');
        $audit->record('school.staff.assignment_deactivated', $request->user()->id, $context->id(), 'staff_class_assignments', (string) $id, [], $request);
        return response()->json(['message' => 'Assignment deactivated.']);
    }
}

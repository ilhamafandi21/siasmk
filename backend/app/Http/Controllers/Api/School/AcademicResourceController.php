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

final class AcademicResourceController extends Controller
{
    private const RESOURCES = [
        'organization-units' => [
            'table' => 'organization_units',
            'rules' => ['parent_id' => 'nullable|integer', 'code' => 'required|string|max:40', 'name' => 'required|string|max:180', 'unit_type' => 'required|string|max:40', 'sort_order' => 'sometimes|integer|min:0', 'is_active' => 'sometimes|boolean'],
        ],
        'study-programs' => [
            'table' => 'study_programs',
            'rules' => ['code' => 'required|string|max:40', 'name' => 'required|string|max:180', 'competency_group' => 'nullable|string|max:120', 'curriculum_reference' => 'nullable|string|max:80', 'is_active' => 'sometimes|boolean'],
        ],
        'academic-years' => [
            'table' => 'academic_years',
            'rules' => ['name' => 'required|string|max:40', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on', 'is_current' => 'sometimes|boolean', 'status' => 'sometimes|in:planned,active,closed'],
        ],
        'semesters' => [
            'table' => 'semesters',
            'rules' => ['academic_year_id' => 'required|integer|exists:tenant.academic_years,id', 'name' => 'required|string|max:40', 'term_number' => 'required|integer|min:1|max:4', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on', 'status' => 'sometimes|in:planned,active,closed'],
        ],
        'subjects' => [
            'table' => 'subjects',
            'rules' => ['code' => 'required|string|max:40', 'name' => 'required|string|max:180', 'subject_group' => 'nullable|string|max:40', 'default_weekly_hours' => 'sometimes|integer|min:0|max:60', 'is_active' => 'sometimes|boolean'],
        ],
        'rooms' => [
            'table' => 'rooms',
            'rules' => ['code' => 'required|string|max:40', 'name' => 'required|string|max:120', 'room_type' => 'sometimes|string|max:40', 'capacity' => 'nullable|integer|min:1|max:10000', 'is_active' => 'sometimes|boolean'],
        ],
        'classes' => [
            'table' => 'academic_classes',
            'rules' => ['academic_year_id' => 'required|integer|exists:tenant.academic_years,id', 'study_program_id' => 'nullable|integer|exists:tenant.study_programs,id', 'default_room_id' => 'nullable|integer|exists:tenant.rooms,id', 'name' => 'required|string|max:120', 'grade_level' => 'required|integer|in:10,11,12,13', 'capacity' => 'nullable|integer|min:1|max:1000', 'status' => 'sometimes|in:active,inactive,archived'],
        ],
        'calendar-events' => [
            'table' => 'school_calendar_events',
            'rules' => ['academic_year_id' => 'nullable|integer|exists:tenant.academic_years,id', 'title' => 'required|string|max:180', 'event_type' => 'required|string|max:40', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on', 'is_school_day' => 'sometimes|boolean', 'description' => 'nullable|string|max:5000'],
        ],
    ];

    public function index(Request $request, string $resource): JsonResponse
    {
        $definition = $this->definition($resource);
        $query = DB::connection('tenant')->table($definition['table'])->orderByDesc('id');

        if ($request->filled('search')) {
            $column = in_array($resource, ['calendar-events'], true) ? 'title' : 'name';
            if (in_array($resource, ['subjects', 'rooms', 'study-programs', 'organization-units'], true)) {
                $query->where(function ($q) use ($request): void {
                    $term = '%'.$request->string('search')->toString().'%';
                    $q->where('name', 'ilike', $term)->orWhere('code', 'ilike', $term);
                });
            } else {
                $query->where($column, 'ilike', '%'.$request->string('search')->toString().'%');
            }
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function store(Request $request, string $resource, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $definition = $this->definition($resource);
        $data = $this->validated($request, $definition, false);
        $this->assertUnique($definition['table'], $data);

        if ($resource === 'academic-years' && ($data['is_current'] ?? false)) {
            DB::connection('tenant')->table('academic_years')->where('is_current', true)->update(['is_current' => false]);
        }

        try {
            $id = DB::connection('tenant')->table($definition['table'])->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw ValidationException::withMessages(['data' => ['Data dengan kombinasi tersebut sudah ada.']]);
            }
            throw $exception;
        }

        $audit->record('school.academic_resource.created', $request->user()->id, $context->id(), $definition['table'], (string) $id, ['resource' => $resource], $request);

        return response()->json(['data' => DB::connection('tenant')->table($definition['table'])->where('id', $id)->first()], 201);
    }

    public function show(string $resource, int $id): JsonResponse
    {
        $definition = $this->definition($resource);
        $item = DB::connection('tenant')->table($definition['table'])->where('id', $id)->first();
        abort_if(!$item, 404, 'Resource not found.');

        return response()->json(['data' => $item]);
    }

    public function update(Request $request, string $resource, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $definition = $this->definition($resource);
        $query = DB::connection('tenant')->table($definition['table'])->where('id', $id);
        abort_if(!$query->exists(), 404, 'Resource not found.');

        $data = $this->validated($request, $definition, true);
        if ($data === []) {
            throw ValidationException::withMessages(['data' => ['Setidaknya satu field harus dikirim.']]);
        }
        $this->assertUnique($definition['table'], $data, $id);

        if ($resource === 'academic-years' && ($data['is_current'] ?? false)) {
            DB::connection('tenant')->table('academic_years')->where('is_current', true)->where('id', '<>', $id)->update(['is_current' => false]);
        }

        $data['updated_at'] = now();
        try {
            $query->update($data);
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw ValidationException::withMessages(['data' => ['Data dengan kombinasi tersebut sudah ada.']]);
            }
            throw $exception;
        }

        $audit->record('school.academic_resource.updated', $request->user()->id, $context->id(), $definition['table'], (string) $id, ['resource' => $resource, 'fields' => array_keys($data)], $request);

        return response()->json(['data' => DB::connection('tenant')->table($definition['table'])->where('id', $id)->first()]);
    }

    public function destroy(Request $request, string $resource, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $definition = $this->definition($resource);
        $query = DB::connection('tenant')->table($definition['table'])->where('id', $id);
        abort_if(!$query->exists(), 404, 'Resource not found.');

        try {
            $query->delete();
        } catch (QueryException) {
            return response()->json(['message' => 'Data tidak dapat dihapus karena masih digunakan oleh data lain.'], 409);
        }

        $audit->record('school.academic_resource.deleted', $request->user()->id, $context->id(), $definition['table'], (string) $id, ['resource' => $resource], $request);

        return response()->json(['message' => 'Data berhasil dihapus.']);
    }

    private function definition(string $resource): array
    {
        abort_unless(isset(self::RESOURCES[$resource]), 404, 'Unknown academic resource.');
        return self::RESOURCES[$resource];
    }

    private function validated(Request $request, array $definition, bool $partial): array
    {
        $rules = [];
        foreach ($definition['rules'] as $field => $rule) {
            $rules[$field] = $partial ? 'sometimes|'.$rule : $rule;
        }
        return $request->validate($rules);
    }

    private function assertUnique(string $table, array $data, ?int $ignoreId = null): void
    {
        if (!isset($data['code'])) {
            return;
        }

        $query = DB::connection('tenant')->table($table)->where('code', $data['code']);
        if ($ignoreId) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['code' => ['Kode sudah digunakan.']]);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505';
    }
}

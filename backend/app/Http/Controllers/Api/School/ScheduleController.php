<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScheduleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('timetable_entries')
            ->join('academic_classes', 'academic_classes.id', '=', 'timetable_entries.academic_class_id')
            ->join('subjects', 'subjects.id', '=', 'timetable_entries.subject_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'timetable_entries.room_id')
            ->leftJoin('staff_profiles', 'staff_profiles.id', '=', 'timetable_entries.teacher_staff_id')
            ->select('timetable_entries.*', 'academic_classes.name as class_name', 'subjects.name as subject_name', 'rooms.name as room_name', 'staff_profiles.full_name as teacher_name')
            ->orderBy('timetable_entries.day_of_week')->orderBy('timetable_entries.starts_at');
        if ($request->filled('academic_year_id')) $query->where('timetable_entries.academic_year_id', (int) $request->query('academic_year_id'));
        if ($request->filled('class_id')) $query->where('timetable_entries.academic_class_id', (int) $request->query('class_id'));
        if ($request->filled('status')) $query->where('timetable_entries.status', $request->string('status')->toString());
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 50), 1), 200)));
    }

    public function create(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $this->validateEntry($request);
        $this->assertNoConflict($data);
        $id = DB::connection('tenant')->table('timetable_entries')->insertGetId($data + [
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $audit->record('school.schedule.entry_created', $request->user()->id, $context->id(), 'timetable_entries', (string) $id, ['class_id' => $data['academic_class_id'], 'day' => $data['day_of_week']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('timetable_entries')->where('id', $id)->first()], 201);
    }

    public function update(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $existing = DB::connection('tenant')->table('timetable_entries')->where('id', $id)->first();
        abort_if(!$existing, 404, 'Timetable entry not found.');
        abort_if($existing->status === 'published', 409, 'Published timetable entries must be unpublished before editing.');
        $data = $this->validateEntry($request, true);
        $merged = array_merge((array) $existing, $data);
        $this->assertNoConflict($merged, $id);
        $data['updated_at'] = now();
        DB::connection('tenant')->table('timetable_entries')->where('id', $id)->update($data);
        $audit->record('school.schedule.entry_updated', $request->user()->id, $context->id(), 'timetable_entries', (string) $id, ['fields' => array_keys($data)], $request);
        return response()->json(['data' => DB::connection('tenant')->table('timetable_entries')->where('id', $id)->first()]);
    }

    public function publish(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $entry = DB::connection('tenant')->table('timetable_entries')->where('id', $id)->first();
        abort_if(!$entry || $entry->status === 'cancelled', 404, 'Active timetable entry not found.');
        $this->assertNoConflict((array) $entry, $id);
        DB::connection('tenant')->table('timetable_entries')->where('id', $id)->update(['status' => 'published', 'updated_at' => now()]);
        $audit->record('school.schedule.entry_published', $request->user()->id, $context->id(), 'timetable_entries', (string) $id, [], $request);
        return response()->json(['message' => 'Timetable entry published.']);
    }

    public function unpublish(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('timetable_entries')->where('id', $id)->where('status', 'published')->update(['status' => 'draft', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Published timetable entry not found.');
        $audit->record('school.schedule.entry_unpublished', $request->user()->id, $context->id(), 'timetable_entries', (string) $id, [], $request);
        return response()->json(['message' => 'Timetable entry returned to draft.']);
    }

    public function delete(Request $request, int $id, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $entry = DB::connection('tenant')->table('timetable_entries')->where('id', $id)->first();
        abort_if(!$entry, 404, 'Timetable entry not found.');
        DB::connection('tenant')->table('timetable_entries')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
        $audit->record('school.schedule.entry_cancelled', $request->user()->id, $context->id(), 'timetable_entries', (string) $id, [], $request);
        return response()->json(['message' => 'Timetable entry cancelled.']);
    }

    private function validateEntry(Request $request, bool $partial = false): array
    {
        $rules = [
            'academic_year_id' => 'required|integer|exists:tenant.academic_years,id',
            'academic_class_id' => 'required|integer|exists:tenant.academic_classes,id',
            'subject_id' => 'required|integer|exists:tenant.subjects,id',
            'room_id' => 'nullable|integer|exists:tenant.rooms,id',
            'teacher_staff_id' => 'nullable|integer|exists:tenant.staff_profiles,id',
            'day_of_week' => 'required|integer|min:1|max:7',
            'period_number' => 'required|integer|min:1|max:30',
            'starts_at' => 'required|date_format:H:i',
            'ends_at' => 'required|date_format:H:i|after:starts_at',
        ];
        $validated = $request->validate(array_map(fn ($rule) => $partial ? 'sometimes|'.$rule : $rule, $rules));
        if (isset($validated['academic_class_id'], $validated['academic_year_id'])) {
            $matches = DB::connection('tenant')->table('academic_classes')->where('id', $validated['academic_class_id'])->where('academic_year_id', $validated['academic_year_id'])->exists();
            if (!$matches) throw ValidationException::withMessages(['academic_class_id' => ['Class does not belong to the selected academic year.']]);
        }
        return $validated;
    }

    private function assertNoConflict(array $data, ?int $ignoreId = null): void
    {
        $classMatchesYear = DB::connection('tenant')->table('academic_classes')
            ->where('id', $data['academic_class_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->exists();
        abort_unless($classMatchesYear, 422, 'Class does not belong to the selected academic year.');

        $query = DB::connection('tenant')->table('timetable_entries')
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('status', '<>', 'cancelled')
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at']);
        if ($ignoreId) $query->where('id', '<>', $ignoreId);
        $query->where(function ($q) use ($data): void {
            $q->where('academic_class_id', $data['academic_class_id']);
            if (!empty($data['teacher_staff_id'])) $q->orWhere('teacher_staff_id', $data['teacher_staff_id']);
            if (!empty($data['room_id'])) $q->orWhere('room_id', $data['room_id']);
        });
        if ($query->exists()) {
            throw ValidationException::withMessages(['schedule' => ['Bentrok jadwal terdeteksi pada kelas, guru, atau ruang.']]);
        }
    }
}

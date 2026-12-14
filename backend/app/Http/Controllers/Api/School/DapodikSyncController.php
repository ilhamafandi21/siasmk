<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DapodikSyncController extends Controller
{
    private const STUDENT_FIELDS = ['student_number', 'national_student_number', 'full_name', 'gender', 'birth_date', 'birth_place', 'religion', 'phone', 'email', 'address', 'status'];

    public function mappings(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('dapodik_field_mappings')->where('local_entity', 'students')->orderBy('local_field')->get());
    }

    public function saveMapping(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'local_field' => ['required', 'in:'.implode(',', self::STUDENT_FIELDS)],
            'dapodik_field' => ['required', 'string', 'max:120'],
            'owner_system' => ['required', 'in:dapodik,siasmk'],
            'transform_configuration' => ['sometimes', 'array'],
        ]);
        DB::connection('tenant')->table('dapodik_field_mappings')->updateOrInsert(
            ['local_entity' => 'students', 'local_field' => $data['local_field'], 'dapodik_field' => $data['dapodik_field']],
            ['owner_system' => $data['owner_system'], 'transform_configuration' => json_encode($data['transform_configuration'] ?? [], JSON_THROW_ON_ERROR), 'is_active' => true, 'updated_at' => now(), 'created_at' => now()]
        );
        $audit->record('school.dapodik.mapping_saved', $request->user()->id, $context->id(), 'dapodik_field_mappings', $data['local_field'], ['dapodik_field' => $data['dapodik_field'], 'owner_system' => $data['owner_system']], $request);
        return response()->json(['message' => 'Field mapping saved.']);
    }

    public function jobs(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('dapodik_sync_jobs')->orderByDesc('id')->paginate(50));
    }

    public function uploadStudentImport(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'job_number' => ['required', 'string', 'max:60'],
            'file' => ['required', 'file', 'max:20480', 'mimes:csv,txt'],
        ]);
        $file = $request->file('file');
        $path = Storage::disk('local')->putFileAs(
            'tenants/'.$context->tenant()->slug.'/dapodik/imports',
            $file,
            Str::uuid().'.csv'
        );
        abort_if(!$path, 500, 'Import file could not be stored.');
        $id = DB::connection('tenant')->table('dapodik_sync_jobs')->insertGetId([
            'job_number' => $data['job_number'], 'direction' => 'import', 'status' => 'uploaded',
            'source_file_key' => $path, 'created_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.dapodik.import_uploaded', $request->user()->id, $context->id(), 'dapodik_sync_jobs', (string) $id, ['file_size' => $file->getSize()], $request);
        return response()->json(['data' => DB::connection('tenant')->table('dapodik_sync_jobs')->where('id', $id)->first()], 201);
    }

    public function validateStudentImport(Request $request, int $jobId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $job = DB::connection('tenant')->table('dapodik_sync_jobs')->where('id', $jobId)->where('direction', 'import')->where('status', 'uploaded')->first();
        abort_if(!$job, 404, 'Uploaded Dapodik import job not found.');
        $mappings = DB::connection('tenant')->table('dapodik_field_mappings')->where('local_entity', 'students')->where('is_active', true)->get();
        $required = ['student_number', 'full_name'];
        foreach ($required as $field) {
            abort_unless($mappings->contains(fn ($mapping) => $mapping->local_field === $field && $mapping->owner_system === 'dapodik'), 422, "A Dapodik-owned mapping for {$field} is required.");
        }

        $handle = fopen(Storage::disk('local')->path($job->source_file_key), 'r');
        abort_if(!$handle, 500, 'Import file could not be opened.');
        $headers = fgetcsv($handle);
        abort_unless(is_array($headers) && count($headers) > 0, 422, 'CSV header row is missing.');
        $headerIndex = array_flip(array_map('trim', $headers));
        $errors = [];
        foreach ($mappings->where('owner_system', 'dapodik') as $mapping) {
            if (!array_key_exists($mapping->dapodik_field, $headerIndex)) $errors[] = "Missing column: {$mapping->dapodik_field}";
        }

        $rowCount = 0; $validCount = 0; $conflictCount = 0; $seenStudentNumbers = []; $seenNsns = [];
        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || $row === []) continue;
            $rowCount++;
            $values = [];
            foreach ($mappings->where('owner_system', 'dapodik') as $mapping) {
                if (isset($headerIndex[$mapping->dapodik_field])) $values[$mapping->local_field] = trim((string) ($row[$headerIndex[$mapping->dapodik_field]] ?? ''));
            }
            $rowErrors = [];
            if (empty($values['student_number'])) $rowErrors[] = 'student_number is empty';
            if (empty($values['full_name'])) $rowErrors[] = 'full_name is empty';
            if (!empty($values['birth_date']) && strtotime($values['birth_date']) === false) $rowErrors[] = 'birth_date is invalid';
            if (!empty($values['student_number'])) {
                if (isset($seenStudentNumbers[$values['student_number']])) $rowErrors[] = 'duplicate student_number in file';
                $seenStudentNumbers[$values['student_number']] = true;
            }
            if (!empty($values['national_student_number'])) {
                if (isset($seenNsns[$values['national_student_number']])) $rowErrors[] = 'duplicate NISN in file';
                $seenNsns[$values['national_student_number']] = true;
            }
            if (!empty($values['student_number']) && !empty($values['national_student_number'])) {
                $byNumber = DB::connection('tenant')->table('students')->where('student_number', $values['student_number'])->first();
                $byNisn = DB::connection('tenant')->table('students')->where('national_student_number', $values['national_student_number'])->first();
                if ($byNumber && $byNisn && (int) $byNumber->id !== (int) $byNisn->id) {
                    $rowErrors[] = 'student_number and NISN point to different existing students';
                    $conflictCount++;
                }
            }
            if ($rowErrors) $errors[] = 'Row '.$rowCount.': '.implode(', ', $rowErrors);
            else $validCount++;
            if (count($errors) >= 100) break;
        }
        fclose($handle);

        $failed = max($rowCount - $validCount, 0);
        $status = $errors ? 'failed' : 'validated';
        DB::connection('tenant')->table('dapodik_sync_jobs')->where('id', $jobId)->update([
            'status' => $status, 'rows_total' => $rowCount, 'rows_success' => $validCount,
            'rows_failed' => $failed, 'conflict_count' => $conflictCount,
            'error_summary' => $errors ? json_encode(array_slice($errors, 0, 100), JSON_THROW_ON_ERROR) : null,
            'completed_at' => $errors ? now() : null, 'updated_at' => now(),
        ]);
        $audit->record('school.dapodik.import_validated', $request->user()->id, $context->id(), 'dapodik_sync_jobs', (string) $jobId, ['rows_total' => $rowCount, 'rows_failed' => $failed], $request);
        return response()->json(['status' => $status, 'rows_total' => $rowCount, 'rows_valid' => $validCount, 'errors' => array_slice($errors, 0, 100)]);
    }

    public function applyStudentImport(Request $request, int $jobId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $job = DB::connection('tenant')->table('dapodik_sync_jobs')->where('id', $jobId)->where('direction', 'import')->where('status', 'validated')->first();
        abort_if(!$job, 404, 'Validated import job not found. Run validation first.');
        $mappings = DB::connection('tenant')->table('dapodik_field_mappings')->where('local_entity', 'students')->where('owner_system', 'dapodik')->where('is_active', true)->get();
        $handle = fopen(Storage::disk('local')->path($job->source_file_key), 'r');
        abort_if(!$handle, 500, 'Import file could not be opened.');
        $headers = fgetcsv($handle);
        $headerIndex = array_flip(array_map('trim', $headers ?: []));
        $counts = ['created' => 0, 'updated' => 0];
        try {
            DB::connection('tenant')->transaction(function () use ($handle, $headerIndex, $mappings, &$counts): void {
                while (($row = fgetcsv($handle)) !== false) {
                    if ($row === [null] || $row === []) continue;
                    $values = [];
                    foreach ($mappings as $mapping) {
                        if (isset($headerIndex[$mapping->dapodik_field])) $values[$mapping->local_field] = trim((string) ($row[$headerIndex[$mapping->dapodik_field]] ?? ''));
                    }
                    if (!empty($values['birth_date'])) $values['birth_date'] = date('Y-m-d', strtotime($values['birth_date']));
                    foreach ($values as $field => $value) {
                        if ($value === '') {
                            if ($field === 'status') unset($values[$field]);
                            else $values[$field] = null;
                        }
                    }
                    $byNumber = DB::connection('tenant')->table('students')->where('student_number', $values['student_number'])->first();
                    $byNisn = !empty($values['national_student_number'])
                        ? DB::connection('tenant')->table('students')->where('national_student_number', $values['national_student_number'])->first()
                        : null;
                    abort_if($byNumber && $byNisn && (int) $byNumber->id !== (int) $byNisn->id, 409, 'Dapodik import conflict: student number and NISN identify different existing students.');
                    $student = $byNumber ?? $byNisn;

                    if ($student) {
                        DB::connection('tenant')->table('students')->where('id', $student->id)->update($values + ['updated_at' => now()]);
                        $counts['updated']++;
                    } else {
                        DB::connection('tenant')->table('students')->insert($values + [
                            'status' => 'active', 'metadata' => '{}', 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $counts['created']++;
                    }
                }
            });
            DB::connection('tenant')->table('dapodik_sync_jobs')->where('id', $jobId)->update([
                'status' => 'completed', 'rows_success' => $counts['created'] + $counts['updated'],
                'completed_at' => now(), 'updated_at' => now(),
            ]);
        } finally {
            fclose($handle);
        }
        $audit->record('school.dapodik.import_applied', $request->user()->id, $context->id(), 'dapodik_sync_jobs', (string) $jobId, $counts, $request);
        return response()->json(['status' => 'completed', 'result' => $counts]);
    }

    public function exportStudents(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): StreamedResponse
    {
        $mappings = DB::connection('tenant')->table('dapodik_field_mappings')->where('local_entity', 'students')->where('is_active', true)->orderBy('dapodik_field')->get();
        abort_if($mappings->isEmpty(), 422, 'Configure student field mappings before export.');
        $rows = DB::connection('tenant')->table('students')->whereNull('deleted_at')->orderBy('student_number')->get();
        $jobNumber = 'EXP-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
        $path = 'tenants/'.$context->tenant()->slug.'/dapodik/exports/'.$jobNumber.'.csv';
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, $mappings->pluck('dapodik_field')->all());
        foreach ($rows as $student) {
            $line = [];
            foreach ($mappings as $mapping) $line[] = $student->{$mapping->local_field} ?? '';
            fputcsv($stream, $line);
        }
        rewind($stream);
        Storage::disk('local')->put($path, stream_get_contents($stream));
        fclose($stream);

        $jobId = DB::connection('tenant')->table('dapodik_sync_jobs')->insertGetId([
            'job_number' => $jobNumber, 'direction' => 'export', 'status' => 'completed',
            'report_file_key' => $path, 'rows_total' => $rows->count(), 'rows_success' => $rows->count(),
            'created_by' => $request->user()->id, 'started_at' => now(), 'completed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.dapodik.export_created', $request->user()->id, $context->id(), 'dapodik_sync_jobs', (string) $jobId, ['rows_total' => $rows->count()], $request);
        return Storage::disk('local')->download($path, $jobNumber.'.csv', ['Content-Type' => 'text/csv']);
    }
}

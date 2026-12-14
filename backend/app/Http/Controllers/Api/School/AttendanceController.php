<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\School\StaffAuthorization;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('attendance_sessions')
            ->join('academic_classes', 'academic_classes.id', '=', 'attendance_sessions.academic_class_id')
            ->where('attendance_sessions.attendance_date', $request->query('date', now()->toDateString()))
            ->select('attendance_sessions.*', 'academic_classes.name as class_name')
            ->orderBy('attendance_sessions.id');

        if ($request->filled('class_id')) {
            $query->where('academic_class_id', (int) $request->query('class_id'));
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function createSession(Request $request, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $data = $request->validate([
            'academic_class_id' => ['required', 'integer', 'exists:tenant.academic_classes,id'],
            'subject_id' => ['nullable', 'integer', 'exists:tenant.subjects,id'],
            'teacher_staff_id' => ['nullable', 'integer', 'exists:tenant.staff_profiles,id'],
            'attendance_date' => ['required', 'date'],
            'session_type' => ['required', 'in:daily,subject,practical,pkl'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'allowed_radius_meters' => ['nullable', 'integer', 'min:10', 'max:2000'],
        ]);

        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $data['teacher_staff_id'] = $staffAuthorization->assertCanTeach($request, (int) $data['academic_class_id'], isset($data['subject_id']) ? (int) $data['subject_id'] : null);
        }

        if (($data['latitude'] ?? null) !== null xor ($data['longitude'] ?? null) !== null) {
            throw ValidationException::withMessages(['location' => ['Latitude dan longitude harus dikirim bersama.']]);
        }

        $id = DB::connection('tenant')->table('attendance_sessions')->insertGetId($data + [
            'status' => 'open',
            'opened_at' => now(),
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.attendance.session_created', $request->user()->id, $context->id(), 'attendance_sessions', (string) $id, ['class_id' => $data['academic_class_id'], 'date' => $data['attendance_date']], $request);

        return response()->json(['data' => DB::connection('tenant')->table('attendance_sessions')->where('id', $id)->first()], 201);
    }

    public function issueQr(Request $request, int $sessionId, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $session = DB::connection('tenant')->table('attendance_sessions')->where('id', $sessionId)->first();
        abort_if(!$session, 404, 'Attendance session not found.');
        abort_if($session->status !== 'open', 409, 'Attendance session is closed.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $staffAuthorization->assertCanTeach($request, (int) $session->academic_class_id, $session->subject_id ? (int) $session->subject_id : null);
        }

        $data = $request->validate(['ttl_seconds' => ['sometimes', 'integer', 'min:15', 'max:300']]);
        $token = Str::random(48);
        $expiresAt = now()->addSeconds($data['ttl_seconds'] ?? 60);

        DB::connection('tenant')->table('attendance_sessions')->where('id', $sessionId)->update([
            'qr_token_hash' => Hash::make($token),
            'qr_expires_at' => $expiresAt,
            'updated_at' => now(),
        ]);

        $audit->record('school.attendance.qr_issued', $request->user()->id, $context->id(), 'attendance_sessions', (string) $sessionId, ['expires_at' => $expiresAt->toIso8601String()], $request);

        return response()->json(['token' => $token, 'expires_at' => $expiresAt->toIso8601String()]);
    }

    public function qrCheckIn(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer'],
            'token' => ['required', 'string', 'size:48'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $studentAccount = DB::connection('tenant')->table('student_user_accounts')
            ->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')
            ->whereNotNull('verified_at')
            ->first();
        abort_unless($studentAccount, 403, 'A verified student account is required.');

        $session = DB::connection('tenant')->table('attendance_sessions')->where('id', $data['session_id'])->first();
        abort_if(!$session || $session->status !== 'open', 404, 'Active attendance session not found.');
        abort_if(!$session->qr_token_hash || !$session->qr_expires_at || now()->greaterThan($session->qr_expires_at), 410, 'QR token has expired.');
        abort_unless(Hash::check($data['token'], $session->qr_token_hash), 403, 'Invalid QR token.');
        abort_if($session->attendance_date !== now()->toDateString(), 409, 'This attendance session is not for today.');

        $enrolled = DB::connection('tenant')->table('student_enrollments')
            ->where('student_id', $studentAccount->student_id)
            ->where('academic_class_id', $session->academic_class_id)
            ->where('enrollment_status', 'active')
            ->exists();
        abort_unless($enrolled, 403, 'Student is not enrolled in this class.');

        if ($session->allowed_radius_meters !== null) {
            if (!isset($data['latitude'], $data['longitude']) || $session->latitude === null || $session->longitude === null) {
                throw ValidationException::withMessages(['location' => ['Lokasi diperlukan untuk presensi sesi ini.']]);
            }
            $distance = $this->distanceMeters((float) $session->latitude, (float) $session->longitude, (float) $data['latitude'], (float) $data['longitude']);
            abort_if($distance > $session->allowed_radius_meters, 403, 'You are outside the permitted attendance radius.');
        }

        try {
            $id = DB::connection('tenant')->table('attendance_records')->insertGetId([
                'attendance_session_id' => $session->id,
                'student_id' => $studentAccount->student_id,
                'attendance_status' => 'present',
                'recorded_at' => now(),
                'recording_method' => 'qr',
                'recorded_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                return response()->json(['message' => 'Presensi untuk sesi ini sudah tercatat.'], 409);
            }
            throw $exception;
        }

        $audit->record('school.attendance.qr_check_in', $request->user()->id, $context->id(), 'attendance_records', (string) $id, ['session_id' => $session->id], $request);

        return response()->json(['message' => 'Presensi berhasil dicatat.', 'data' => ['id' => $id, 'status' => 'present']], 201);
    }

    public function markManual(Request $request, int $sessionId, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'attendance_status' => ['required', 'in:present,late,excused,sick,absent'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $session = DB::connection('tenant')->table('attendance_sessions')->where('id', $sessionId)->first();
        abort_if(!$session || $session->status !== 'open', 404, 'Open attendance session not found.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $staffAuthorization->assertCanTeach($request, (int) $session->academic_class_id, $session->subject_id ? (int) $session->subject_id : null);
        }

        $enrolled = DB::connection('tenant')->table('student_enrollments')
            ->where('student_id', $data['student_id'])
            ->where('academic_class_id', $session->academic_class_id)
            ->where('enrollment_status', 'active')
            ->exists();
        abort_unless($enrolled, 422, 'Student is not enrolled in this class.');

        DB::connection('tenant')->table('attendance_records')->updateOrInsert(
            ['attendance_session_id' => $sessionId, 'student_id' => $data['student_id']],
            $data + ['recording_method' => 'manual', 'recorded_by' => $request->user()->id, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        );

        $record = DB::connection('tenant')->table('attendance_records')->where('attendance_session_id', $sessionId)->where('student_id', $data['student_id'])->first();
        $audit->record('school.attendance.manual_recorded', $request->user()->id, $context->id(), 'attendance_records', (string) $record->id, ['session_id' => $sessionId, 'status' => $data['attendance_status']], $request);

        return response()->json(['data' => $record]);
    }

    public function closeSession(Request $request, int $sessionId, PlatformAuditEventWriter $audit, TenantContext $context, StaffAuthorization $staffAuthorization): JsonResponse
    {
        $session = DB::connection('tenant')->table('attendance_sessions')->where('id', $sessionId)->first();
        abort_if(!$session, 404, 'Attendance session not found.');
        if (!$staffAuthorization->isSchoolAdministrator($request, $context->id())) {
            $staffAuthorization->assertCanTeach($request, (int) $session->academic_class_id, $session->subject_id ? (int) $session->subject_id : null);
        }

        $updated = DB::connection('tenant')->table('attendance_sessions')->where('id', $sessionId)->where('status', 'open')->update([
            'status' => 'closed',
            'qr_token_hash' => null,
            'qr_expires_at' => null,
            'closed_at' => now(),
            'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Open attendance session not found.');

        $audit->record('school.attendance.session_closed', $request->user()->id, $context->id(), 'attendance_sessions', (string) $sessionId, [], $request);

        return response()->json(['message' => 'Attendance session closed.']);
    }

    private function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}

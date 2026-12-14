<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StudentPortalController extends Controller
{
    private function studentId(Request $request): int
    {
        $account = DB::connection('tenant')->table('student_user_accounts')
            ->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')
            ->whereNotNull('verified_at')
            ->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        return (int) $account->student_id;
    }

    public function profile(Request $request): JsonResponse
    {
        $student = DB::connection('tenant')->table('students')->where('id', $this->studentId($request))->whereNull('deleted_at')->first();
        abort_if(!$student, 404, 'Student not found.');
        return response()->json(['data' => $student]);
    }

    public function attendance(Request $request): JsonResponse
    {
        $id = $this->studentId($request);
        $query = DB::connection('tenant')->table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->join('academic_classes', 'academic_classes.id', '=', 'attendance_sessions.academic_class_id')
            ->where('attendance_records.student_id', $id)
            ->select('attendance_records.attendance_status', 'attendance_records.recorded_at', 'attendance_records.recording_method', 'attendance_sessions.attendance_date', 'attendance_sessions.session_type', 'academic_classes.name as class_name')
            ->orderByDesc('attendance_sessions.attendance_date');
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 30), 1), 100)));
    }

    public function grades(Request $request): JsonResponse
    {
        $id = $this->studentId($request);
        $items = DB::connection('tenant')->table('assessment_scores')
            ->join('assessments', 'assessments.id', '=', 'assessment_scores.assessment_id')
            ->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->where('assessment_scores.student_id', $id)
            ->whereIn('assessment_scores.status', ['submitted', 'locked'])
            ->select('subjects.name as subject_name', 'assessments.title', 'assessments.assessment_type', 'assessment_scores.score', 'assessments.maximum_score', 'assessment_scores.feedback', 'assessment_scores.status')
            ->orderByDesc('assessments.assessment_date')
            ->paginate(min(max((int) $request->query('per_page', 30), 1), 100));
        return response()->json($items);
    }

    public function schedule(Request $request): JsonResponse
    {
        $id = $this->studentId($request);
        $enrollment = DB::connection('tenant')->table('student_enrollments')
            ->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->where('student_enrollments.student_id', $id)
            ->where('student_enrollments.enrollment_status', 'active')
            ->where('academic_years.is_current', true)
            ->select('student_enrollments.academic_class_id')
            ->first();
        abort_if(!$enrollment || !$enrollment->academic_class_id, 404, 'No active class enrollment found.');

        $items = DB::connection('tenant')->table('timetable_entries')
            ->join('subjects', 'subjects.id', '=', 'timetable_entries.subject_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'timetable_entries.room_id')
            ->leftJoin('staff_profiles', 'staff_profiles.id', '=', 'timetable_entries.teacher_staff_id')
            ->where('timetable_entries.academic_class_id', $enrollment->academic_class_id)
            ->where('timetable_entries.status', 'published')
            ->select('timetable_entries.day_of_week', 'timetable_entries.period_number', 'timetable_entries.starts_at', 'timetable_entries.ends_at', 'subjects.name as subject_name', 'rooms.name as room_name', 'staff_profiles.full_name as teacher_name')
            ->orderBy('timetable_entries.day_of_week')->orderBy('timetable_entries.period_number')->get();

        return response()->json(['data' => $items]);
    }
}

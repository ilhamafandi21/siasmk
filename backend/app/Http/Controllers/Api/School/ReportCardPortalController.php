<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportCardPortalController extends Controller
{
    public function student(Request $request): JsonResponse
    {
        $account = DB::connection('tenant')->table('student_user_accounts')
            ->where('platform_user_id', $request->user()->id)->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified student portal account required.');
        return response()->json(DB::connection('tenant')->table('report_cards')
            ->join('semesters', 'semesters.id', '=', 'report_cards.semester_id')
            ->join('academic_years', 'academic_years.id', '=', 'report_cards.academic_year_id')
            ->where('report_cards.student_id', $account->student_id)->where('report_cards.status', 'published')
            ->select('report_cards.id', 'report_cards.status', 'report_cards.attendance_summary', 'report_cards.homeroom_note', 'semesters.name as semester', 'academic_years.name as academic_year')
            ->orderByDesc('academic_years.starts_on')->orderByDesc('semesters.term_number')->get());
    }

    public function guardian(Request $request, int $studentId): JsonResponse
    {
        $account = DB::connection('tenant')->table('guardian_user_accounts')
            ->where('platform_user_id', $request->user()->id)->where('status', 'active')->whereNotNull('verified_at')->first();
        abort_unless($account, 403, 'Verified guardian portal account required.');
        $linked = DB::connection('tenant')->table('student_guardians')
            ->where('guardian_id', $account->guardian_id)->where('student_id', $studentId)->where('portal_access_enabled', true)->exists();
        abort_unless($linked, 404, 'Student is not linked to this guardian account.');
        return response()->json(DB::connection('tenant')->table('report_cards')
            ->join('semesters', 'semesters.id', '=', 'report_cards.semester_id')
            ->join('academic_years', 'academic_years.id', '=', 'report_cards.academic_year_id')
            ->where('report_cards.student_id', $studentId)->where('report_cards.status', 'published')
            ->select('report_cards.id', 'report_cards.status', 'report_cards.attendance_summary', 'report_cards.homeroom_note', 'semesters.name as semester', 'academic_years.name as academic_year')
            ->orderByDesc('academic_years.starts_on')->orderByDesc('semesters.term_number')->get());
    }
}

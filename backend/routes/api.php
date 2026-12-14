<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\School\AcademicResourceController;
use App\Http\Controllers\Api\School\AttendanceController;
use App\Http\Controllers\Api\School\AssessmentController;
use App\Http\Controllers\Api\School\PeopleController;
use App\Http\Controllers\Api\TenantContextController;
use App\Http\Middleware\EnsurePlatformRole;
use App\Http\Middleware\EnsureSchoolRole;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'service' => 'siasmk-api',
            'version' => 'v1',
        ]);
    });

    Route::middleware(['auth:sanctum', EnsurePlatformRole::class.':platform_super_admin,platform_admin'])
        ->get('/platform/status', fn () => response()->json(['status' => 'ok', 'scope' => 'platform-admin']));

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/school/context', [TenantContextController::class, 'show'])
                ->middleware(ResolveTenant::class);
        });
    });

    Route::prefix('school')
        ->middleware(['auth:sanctum', ResolveTenant::class])
        ->group(function (): void {
            Route::get('/context', [TenantContextController::class, 'show']);

            Route::prefix('academic')
                ->middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher,school_treasurer,school_tu')
                ->group(function (): void {
                    Route::get('/{resource}', [AcademicResourceController::class, 'index']);
                    Route::get('/{resource}/{id}', [AcademicResourceController::class, 'show'])->whereNumber('id');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->group(function (): void {
                    Route::get('/attendance/sessions', [AttendanceController::class, 'index']);
                    Route::get('/assessments', [AssessmentController::class, 'assessments']);
                    Route::get('/assessment-components', [AssessmentController::class, 'components']);
                });

            Route::middleware(EnsureSchoolRole::class.':student')
                ->post('/attendance/qr/check-in', [AttendanceController::class, 'qrCheckIn'])
                ->middleware('throttle:10,1');

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->group(function (): void {
                    Route::post('/attendance/sessions', [AttendanceController::class, 'createSession']);
                    Route::post('/attendance/sessions/{sessionId}/qr', [AttendanceController::class, 'issueQr'])->whereNumber('sessionId');
                    Route::post('/attendance/sessions/{sessionId}/records', [AttendanceController::class, 'markManual'])->whereNumber('sessionId');
                    Route::post('/attendance/sessions/{sessionId}/close', [AttendanceController::class, 'closeSession'])->whereNumber('sessionId');
                    Route::post('/assessments', [AssessmentController::class, 'createAssessment']);
                    Route::post('/assessments/{assessmentId}/publish', [AssessmentController::class, 'publishAssessment'])->whereNumber('assessmentId');
                    Route::post('/assessments/{assessmentId}/scores', [AssessmentController::class, 'recordScore'])->whereNumber('assessmentId');
                    Route::post('/grade-scores/{scoreId}/change-requests', [AssessmentController::class, 'requestGradeChange'])->whereNumber('scoreId');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum')
                ->group(function (): void {
                    Route::post('/assessment-components', [AssessmentController::class, 'createComponent']);
                    Route::post('/assessments/{assessmentId}/lock-grades', [AssessmentController::class, 'lockGrades'])->whereNumber('assessmentId');
                    Route::post('/grade-change-requests/{requestId}/review', [AssessmentController::class, 'reviewGradeChange'])->whereNumber('requestId');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->group(function (): void {
                    Route::get('/students', [PeopleController::class, 'students']);
                    Route::get('/students/{id}', [PeopleController::class, 'showStudent'])->whereNumber('id');
                    Route::get('/staff', [PeopleController::class, 'staff']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu,homeroom_teacher')
                ->group(function (): void {
                    Route::post('/students', [PeopleController::class, 'createStudent']);
                    Route::patch('/students/{id}', [PeopleController::class, 'updateStudent'])->whereNumber('id');
                    Route::post('/students/{id}/enrollments', [PeopleController::class, 'enrollStudent'])->whereNumber('id');
                    Route::post('/students/{id}/guardians', [PeopleController::class, 'linkGuardian'])->whereNumber('id');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->post('/staff', [PeopleController::class, 'createStaff']);

            Route::prefix('academic')
                ->middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum')
                ->group(function (): void {
                    Route::post('/{resource}', [AcademicResourceController::class, 'store']);
                    Route::put('/{resource}/{id}', [AcademicResourceController::class, 'update'])->whereNumber('id');
                    Route::patch('/{resource}/{id}', [AcademicResourceController::class, 'update'])->whereNumber('id');
                    Route::delete('/{resource}/{id}', [AcademicResourceController::class, 'destroy'])->whereNumber('id');
                });
        });
});

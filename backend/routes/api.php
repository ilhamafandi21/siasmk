<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PasswordRecoveryController;
use App\Http\Controllers\Api\School\AcademicResourceController;
use App\Http\Controllers\Api\School\AbsenceRequestController;
use App\Http\Controllers\Api\School\AdmissionController;
use App\Http\Controllers\Api\School\AssessmentController;
use App\Http\Controllers\Api\School\AttendanceController;
use App\Http\Controllers\Api\School\ParentPortalController;
use App\Http\Controllers\Api\School\PeopleController;
use App\Http\Controllers\Api\School\PortalAccessController;
use App\Http\Controllers\Api\School\ScheduleController;
use App\Http\Controllers\Api\School\StudentPortalController;
use App\Http\Controllers\Api\School\StudentLifecycleController;
use App\Http\Controllers\Api\School\SchoolProfileController;
use App\Http\Controllers\Api\School\SchoolAccessControlController;
use App\Http\Controllers\Api\School\CurriculumController;
use App\Http\Controllers\Api\School\StaffAssignmentController;
use App\Http\Controllers\Api\School\FinanceController;
use App\Http\Controllers\Api\School\AssetInventoryController;
use App\Http\Controllers\Api\School\HumanResourcesController;
use App\Http\Controllers\Api\School\OfficeLibraryController;
use App\Http\Controllers\Api\School\ArchiveFileController;
use App\Http\Controllers\Api\School\ReportCardController;
use App\Http\Controllers\Api\School\ReportCardPortalController;
use App\Http\Controllers\Api\School\DataGovernanceController;
use App\Http\Controllers\Api\School\IntegrationController;
use App\Http\Controllers\Api\School\DapodikSyncController;
use App\Http\Controllers\Api\School\LearningController;
use App\Http\Controllers\Api\Webhooks\WhatsAppWebhookController;
use App\Http\Controllers\Api\Webhooks\PaymentWebhookController;
use App\Http\Controllers\Api\TenantContextController;
use App\Http\Controllers\Api\TenantRegistrationController;
use App\Http\Middleware\EnsurePlatformRole;
use App\Http\Middleware\EnsureSchoolRole;
use App\Http\Middleware\EnsureSchoolPermission;
use App\Http\Middleware\ResolveInvitationTenant;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'service' => 'siasmk-api',
        'version' => 'v1',
    ]));

    Route::post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'handle'])->middleware('throttle:120,1');
    Route::get('/webhooks/whatsapp/{tenantSlug}', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1');
    Route::post('/webhooks/whatsapp/{tenantSlug}', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:120,1');

    Route::post('/public/school-registration-requests', [TenantRegistrationController::class, 'store'])
        ->middleware('throttle:3,60');

    Route::middleware(['auth:sanctum', EnsurePlatformRole::class.':platform_super_admin,platform_admin'])
        ->prefix('platform')
        ->group(function (): void {
            Route::get('/status', fn () => response()->json(['status' => 'ok', 'scope' => 'platform-admin']));
            Route::get('/tenant-registration-requests', [TenantRegistrationController::class, 'index']);
            Route::post('/tenant-registration-requests/{requestId}/review', [TenantRegistrationController::class, 'review'])->whereNumber('requestId');
        });

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/password/forgot', [PasswordRecoveryController::class, 'requestReset'])->middleware('throttle:3,60');
        Route::post('/password/reset', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:5,1');
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/sessions', [AuthController::class, 'sessions']);
            Route::delete('/sessions/{tokenId}', [AuthController::class, 'revokeSession'])->whereNumber('tokenId');
            Route::post('/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
            Route::post('/mfa/setup', [AuthController::class, 'mfaSetup'])->middleware('throttle:3,1');
            Route::post('/mfa/confirm', [AuthController::class, 'mfaConfirm'])->middleware('throttle:5,1');
            Route::post('/mfa/disable', [AuthController::class, 'mfaDisable'])->middleware('throttle:5,1');
            Route::get('/school/context', [TenantContextController::class, 'show'])->middleware(ResolveTenant::class);
        });
    });

    // Invitation claims use a tenant selector plus a single-use secret; membership is created only after verification.
    Route::post('/school/portal/claim', [PortalAccessController::class, 'claim'])
        ->middleware(['auth:sanctum', ResolveInvitationTenant::class, 'throttle:5,1']);

    Route::prefix('school')
        ->middleware(['auth:sanctum', ResolveTenant::class])
        ->group(function (): void {
            Route::get('/context', [TenantContextController::class, 'show']);

            Route::middleware(EnsureSchoolRole::class.':school_administrator')
                ->prefix('access-control')
                ->group(function (): void {
                    Route::get('/role-permissions', [SchoolAccessControlController::class, 'index']);
                    Route::put('/role-permissions/{roleKey}/{permissionKey}', [SchoolAccessControlController::class, 'update']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->prefix('learning')
                ->group(function (): void {
                    Route::get('/assignments', [LearningController::class, 'assignments']);
                    Route::post('/assignments', [LearningController::class, 'createAssignment']);
                    Route::post('/assignments/{assignmentId}/publish', [LearningController::class, 'publishAssignment'])->whereNumber('assignmentId');
                    Route::get('/assignments/{assignmentId}/submissions', [LearningController::class, 'submissions'])->whereNumber('assignmentId');
                    Route::post('/submissions/{submissionId}/grade', [LearningController::class, 'gradeSubmission'])->whereNumber('submissionId');
                    Route::get('/question-banks', [LearningController::class, 'questionBanks']);
                    Route::post('/question-banks', [LearningController::class, 'createQuestionBank']);
                    Route::post('/question-banks/{bankId}/questions', [LearningController::class, 'createQuestion'])->whereNumber('bankId');
                    Route::get('/exams', [LearningController::class, 'exams']);
                    Route::post('/exams', [LearningController::class, 'createExam']);
                    Route::post('/exams/{examId}/publish', [LearningController::class, 'publishExam'])->whereNumber('examId');
                    Route::post('/exam-answers/{answerId}/grade', [LearningController::class, 'gradeEssayAnswer'])->whereNumber('answerId');
                    Route::post('/remedial', [LearningController::class, 'createRemedial']);
                    Route::post('/enrichment', [LearningController::class, 'createEnrichment']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->prefix('pkl')
                ->group(function (): void {
                    Route::get('/placements', [LearningController::class, 'pklPlacements']);
                    Route::post('/placements', [LearningController::class, 'createPklPlacement']);
                    Route::post('/placements/{placementId}/evaluations', [LearningController::class, 'evaluatePkl'])->whereNumber('placementId');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->group(function (): void {
                    Route::post('/ukk-assessments', [LearningController::class, 'createUkkAssessment']);
                    Route::get('/portfolio/items', [LearningController::class, 'portfolioItems']);
                    Route::post('/portfolio/items', [LearningController::class, 'createPortfolioItem']);
                    Route::post('/portfolio/items/{itemId}/review', [LearningController::class, 'reviewPortfolioItem'])->whereNumber('itemId');
                    Route::get('/certifications', [LearningController::class, 'certifications']);
                    Route::post('/certifications', [LearningController::class, 'createCertification']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,homeroom_teacher')
                ->prefix('report-cards')
                ->group(function (): void {
                    Route::get('/', [ReportCardController::class, 'index']);
                    Route::get('/{reportCardId}', [ReportCardController::class, 'show'])->whereNumber('reportCardId');
                    Route::post('/generate', [ReportCardController::class, 'generate']);
                    Route::post('/{reportCardId}/submit', [ReportCardController::class, 'submit'])->whereNumber('reportCardId');
                    Route::post('/{reportCardId}/review', [ReportCardController::class, 'review'])->whereNumber('reportCardId');
                    Route::post('/{reportCardId}/approve', [ReportCardController::class, 'approve'])->whereNumber('reportCardId')->middleware(EnsureSchoolPermission::class.':academics.report_cards.approve');
                    Route::post('/{reportCardId}/publish', [ReportCardController::class, 'publish'])->whereNumber('reportCardId')->middleware(EnsureSchoolPermission::class.':academics.report_cards.publish');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal')
                ->prefix('privacy')
                ->group(function (): void {
                    Route::get('/consents', [DataGovernanceController::class, 'consents']);
                    Route::post('/consents', [DataGovernanceController::class, 'grantConsent'])->middleware(EnsureSchoolPermission::class.':privacy.consents.manage');
                    Route::post('/consents/{consentId}/withdraw', [DataGovernanceController::class, 'withdrawConsent'])->whereNumber('consentId')->middleware(EnsureSchoolPermission::class.':privacy.consents.manage');
                    Route::get('/data-subject-requests', [DataGovernanceController::class, 'dataSubjectRequests']);
                    Route::post('/data-subject-requests', [DataGovernanceController::class, 'createDataSubjectRequest'])->middleware(EnsureSchoolPermission::class.':privacy.data_subject_requests.manage');
                    Route::post('/data-subject-requests/{requestId}/update', [DataGovernanceController::class, 'updateDataSubjectRequest'])->whereNumber('requestId')->middleware(EnsureSchoolPermission::class.':privacy.data_subject_requests.manage');
                    Route::get('/security-incidents', [DataGovernanceController::class, 'securityIncidents']);
                    Route::post('/security-incidents', [DataGovernanceController::class, 'createSecurityIncident'])->middleware(EnsureSchoolPermission::class.':privacy.incidents.manage');
                    Route::patch('/security-incidents/{incidentId}', [DataGovernanceController::class, 'updateSecurityIncident'])->whereNumber('incidentId')->middleware(EnsureSchoolPermission::class.':privacy.incidents.manage');
                    Route::get('/whatsapp-consents', [DataGovernanceController::class, 'whatsappConsents']);
                    Route::post('/whatsapp-consents', [DataGovernanceController::class, 'recordWhatsappConsent'])->middleware(EnsureSchoolPermission::class.':privacy.consents.manage');
                    Route::post('/whatsapp-consents/{consentId}/withdraw', [DataGovernanceController::class, 'withdrawWhatsappConsent'])->whereNumber('consentId')->middleware(EnsureSchoolPermission::class.':privacy.consents.manage');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->prefix('dapodik')
                ->group(function (): void {
                    Route::get('/mappings', [DapodikSyncController::class, 'mappings']);
                    Route::post('/mappings', [DapodikSyncController::class, 'saveMapping']);
                    Route::get('/jobs', [DapodikSyncController::class, 'jobs']);
                    Route::post('/imports/students', [DapodikSyncController::class, 'uploadStudentImport']);
                    Route::post('/jobs/{jobId}/validate', [DapodikSyncController::class, 'validateStudentImport'])->whereNumber('jobId');
                    Route::post('/jobs/{jobId}/apply', [DapodikSyncController::class, 'applyStudentImport'])->whereNumber('jobId')->middleware(EnsureSchoolPermission::class.':dapodik.import.apply');
                    Route::get('/exports/students', [DapodikSyncController::class, 'exportStudents']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->prefix('integrations/whatsapp')
                ->group(function (): void {
                    Route::get('/config', [IntegrationController::class, 'whatsappConfig']);
                    Route::put('/config', [IntegrationController::class, 'configureWhatsapp']);
                    Route::post('/verify', [IntegrationController::class, 'verifyWhatsapp']);
                    Route::post('/templates', [IntegrationController::class, 'createWhatsappTemplate']);
                    Route::post('/templates/{templateId}/approve', [IntegrationController::class, 'approveWhatsappTemplate'])->whereNumber('templateId');
                    Route::post('/messages', [IntegrationController::class, 'enqueueWhatsapp']);
                    Route::get('/outbox', [IntegrationController::class, 'outbox']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_treasurer')
                ->prefix('finance')
                ->group(function (): void {
                    Route::get('/accounts', [FinanceController::class, 'accounts']);
                    Route::get('/reports/trial-balance', [FinanceController::class, 'trialBalance'])->middleware(EnsureSchoolPermission::class.':finance.reports.view');
                    Route::get('/reports/income-statement', [FinanceController::class, 'incomeStatement'])->middleware(EnsureSchoolPermission::class.':finance.reports.view');
                    Route::get('/reports/balance-sheet', [FinanceController::class, 'balanceSheet'])->middleware(EnsureSchoolPermission::class.':finance.reports.view');
                    Route::post('/accounts', [FinanceController::class, 'createAccount'])->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::get('/fiscal-periods', [FinanceController::class, 'fiscalPeriods']);
                    Route::post('/fiscal-periods', [FinanceController::class, 'createFiscalPeriod'])->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::post('/fiscal-periods/{periodId}/close', [FinanceController::class, 'closeFiscalPeriod'])->whereNumber('periodId')->middleware(EnsureSchoolPermission::class.':finance.periods.close');
                    Route::get('/journal-entries', [FinanceController::class, 'journalEntries']);
                    Route::post('/journal-entries', [FinanceController::class, 'createJournalEntry'])->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::post('/journal-entries/{entryId}/lines', [FinanceController::class, 'addJournalLine'])->whereNumber('entryId')->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::post('/journal-entries/{entryId}/post', [FinanceController::class, 'postJournalEntry'])->whereNumber('entryId')->middleware(EnsureSchoolPermission::class.':finance.journals.post');
                    Route::get('/invoices', [FinanceController::class, 'invoices']);
                    Route::post('/invoices', [FinanceController::class, 'createInvoice'])->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::post('/payments', [FinanceController::class, 'recordPayment'])->middleware(EnsureSchoolPermission::class.':finance.payments.record');
                    Route::post('/payments/{paymentId}/refunds', [FinanceController::class, 'requestRefund'])->whereNumber('paymentId')->middleware(EnsureSchoolPermission::class.':finance.operations.manage');
                    Route::post('/refunds/{refundId}/review', [FinanceController::class, 'reviewRefund'])->whereNumber('refundId')->middleware(EnsureSchoolPermission::class.':finance.refunds.approve');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->prefix('assets')
                ->group(function (): void {
                    Route::get('/', [AssetInventoryController::class, 'assets'])->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                    Route::post('/categories', [AssetInventoryController::class, 'createAssetCategory'])->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                    Route::post('/', [AssetInventoryController::class, 'createAsset'])->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                    Route::post('/{assetId}/assignments', [AssetInventoryController::class, 'assignAsset'])->whereNumber('assetId')->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                    Route::post('/assignments/{assignmentId}/return', [AssetInventoryController::class, 'returnAsset'])->whereNumber('assignmentId')->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                    Route::post('/{assetId}/maintenance', [AssetInventoryController::class, 'createMaintenanceOrder'])->whereNumber('assetId')->middleware(EnsureSchoolPermission::class.':operations.assets.manage');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu,school_treasurer')
                ->prefix('inventory')
                ->group(function (): void {
                    Route::get('/items', [AssetInventoryController::class, 'inventoryItems'])->middleware(EnsureSchoolPermission::class.':operations.inventory.manage');
                    Route::post('/items', [AssetInventoryController::class, 'createInventoryItem'])->middleware(EnsureSchoolPermission::class.':operations.inventory.manage');
                    Route::post('/items/{itemId}/transactions', [AssetInventoryController::class, 'stockTransaction'])->whereNumber('itemId')->middleware(EnsureSchoolPermission::class.':operations.inventory.manage');
                    Route::get('/procurement-requests', [AssetInventoryController::class, 'procurementRequests'])->middleware(EnsureSchoolPermission::class.':operations.inventory.manage');
                    Route::post('/procurement-requests', [AssetInventoryController::class, 'createProcurementRequest'])->middleware(EnsureSchoolPermission::class.':operations.inventory.manage');
                    Route::post('/procurement-requests/{requestId}/review', [AssetInventoryController::class, 'reviewProcurementRequest'])->whereNumber('requestId')->middleware(EnsureSchoolPermission::class.':inventory.procurement.review');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->prefix('office')
                ->group(function (): void {
                    Route::get('/correspondence', [OfficeLibraryController::class, 'correspondence'])->middleware(EnsureSchoolPermission::class.':operations.office.manage');
                    Route::post('/correspondence', [OfficeLibraryController::class, 'createCorrespondence'])->middleware(EnsureSchoolPermission::class.':operations.office.manage');
                    Route::get('/retention-policies', [OfficeLibraryController::class, 'retentionPolicies'])->middleware(EnsureSchoolPermission::class.':operations.office.manage');
                    Route::post('/retention-policies', [OfficeLibraryController::class, 'createRetentionPolicy'])->middleware(EnsureSchoolPermission::class.':operations.office.manage');
                    Route::get('/archive-documents', [OfficeLibraryController::class, 'archiveDocuments'])->middleware(EnsureSchoolPermission::class.':operations.archive.view');
                    Route::post('/archive-documents', [ArchiveFileController::class, 'upload'])->middleware(EnsureSchoolPermission::class.':operations.archive.manage');
                    Route::get('/archive-documents/{documentId}/download', [ArchiveFileController::class, 'download'])->whereNumber('documentId')->middleware(EnsureSchoolPermission::class.':operations.archive.view');
                    Route::post('/archive-documents/metadata', [OfficeLibraryController::class, 'registerArchiveDocument'])->middleware(EnsureSchoolPermission::class.':operations.archive.manage');
                    Route::post('/legal-holds', [OfficeLibraryController::class, 'placeLegalHold'])->middleware(EnsureSchoolPermission::class.':operations.archive.legal_holds.manage');
                    Route::post('/legal-holds/{holdId}/release', [OfficeLibraryController::class, 'releaseLegalHold'])->whereNumber('holdId')->middleware(EnsureSchoolPermission::class.':operations.archive.legal_holds.manage');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->prefix('library')
                ->group(function (): void {
                    Route::get('/books', [OfficeLibraryController::class, 'books'])->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                    Route::post('/books', [OfficeLibraryController::class, 'createBook'])->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                    Route::post('/books/{bookId}/copies', [OfficeLibraryController::class, 'createCopy'])->whereNumber('bookId')->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                    Route::get('/loans', [OfficeLibraryController::class, 'loans'])->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                    Route::post('/loans', [OfficeLibraryController::class, 'createLoan'])->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                    Route::post('/loans/{loanId}/return', [OfficeLibraryController::class, 'returnLoan'])->whereNumber('loanId')->middleware(EnsureSchoolPermission::class.':operations.library.manage');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu,school_treasurer')
                ->prefix('hr')
                ->group(function (): void {
                    Route::get('/contracts', [HumanResourcesController::class, 'contracts'])->middleware(EnsureSchoolPermission::class.':hr.staff.manage');
                    Route::post('/contracts', [HumanResourcesController::class, 'createContract'])->middleware(EnsureSchoolPermission::class.':hr.staff.manage');
                    Route::get('/leave-requests', [HumanResourcesController::class, 'leaveRequests'])->middleware(EnsureSchoolPermission::class.':hr.leave.manage');
                    Route::post('/leave-requests', [HumanResourcesController::class, 'createLeaveRequest'])->middleware(EnsureSchoolPermission::class.':hr.leave.manage');
                    Route::post('/leave-requests/{leaveId}/review', [HumanResourcesController::class, 'reviewLeaveRequest'])->whereNumber('leaveId')->middleware(EnsureSchoolPermission::class.':hr.leave.manage');
                    Route::get('/payroll-periods', [HumanResourcesController::class, 'payrollPeriods'])->middleware(EnsureSchoolPermission::class.':hr.payroll.view');
                    Route::post('/payroll-periods', [HumanResourcesController::class, 'createPayrollPeriod'])->middleware(EnsureSchoolPermission::class.':hr.payroll.manage');
                    Route::get('/payroll-runs', [HumanResourcesController::class, 'payrollRuns'])->middleware(EnsureSchoolPermission::class.':hr.payroll.view');
                    Route::post('/payroll-runs', [HumanResourcesController::class, 'createPayrollRun'])->middleware(EnsureSchoolPermission::class.':hr.payroll.manage');
                    Route::post('/payroll-runs/{runId}/submit', [HumanResourcesController::class, 'submitPayrollRun'])->whereNumber('runId')->middleware(EnsureSchoolPermission::class.':hr.payroll.manage');
                    Route::post('/payroll-runs/{runId}/approve', [HumanResourcesController::class, 'approvePayrollRun'])->whereNumber('runId')->middleware(EnsureSchoolPermission::class.':hr.payroll.approve');
                    Route::post('/payroll-runs/{runId}/paid', [HumanResourcesController::class, 'markPayrollPaid'])->whereNumber('runId')->middleware(EnsureSchoolPermission::class.':hr.payroll.mark_paid');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal')
                ->group(function (): void {
                    Route::get('/profile', [SchoolProfileController::class, 'show']);
                    Route::put('/profile', [SchoolProfileController::class, 'update']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum')
                ->prefix('curriculum')
                ->group(function (): void {
                    Route::get('/', [CurriculumController::class, 'index']);
                    Route::post('/', [CurriculumController::class, 'create'])->middleware(EnsureSchoolPermission::class.':academics.curriculum.manage');
                    Route::post('/{id}/submit', [CurriculumController::class, 'submit'])->whereNumber('id')->middleware(EnsureSchoolPermission::class.':academics.curriculum.manage');
                    Route::post('/{id}/review', [CurriculumController::class, 'review'])->whereNumber('id')->middleware(EnsureSchoolPermission::class.':academics.curriculum.manage');
                });

            Route::middleware(EnsureSchoolRole::class.':principal')
                ->post('/curriculum/{id}/activate', [CurriculumController::class, 'activate'])->whereNumber('id')->middleware(EnsureSchoolPermission::class.':academics.curriculum.activate');

            Route::middleware(EnsureSchoolRole::class.':student')
                ->prefix('student-portal')
                ->group(function (): void {
                    Route::get('/profile', [StudentPortalController::class, 'profile']);
                    Route::get('/report-cards', [ReportCardPortalController::class, 'student']);
                    Route::get('/assignments', [LearningController::class, 'studentAssignments']);
                    Route::post('/assignments/{assignmentId}/submit', [LearningController::class, 'submitAssignment'])->whereNumber('assignmentId');
                    Route::get('/exams', [LearningController::class, 'studentExams']);
                    Route::post('/exams/{examId}/start', [LearningController::class, 'startExam'])->whereNumber('examId');
                    Route::post('/exam-attempts/{attemptId}/answers', [LearningController::class, 'answerExam'])->whereNumber('attemptId');
                    Route::post('/exam-attempts/{attemptId}/submit', [LearningController::class, 'submitExam'])->whereNumber('attemptId');
                    Route::get('/attendance', [StudentPortalController::class, 'attendance']);
                    Route::get('/grades', [StudentPortalController::class, 'grades']);
                    Route::get('/schedule', [StudentPortalController::class, 'schedule']);
                });

            Route::middleware(EnsureSchoolRole::class.':parent_guardian')
                ->prefix('parent-portal')
                ->group(function (): void {
                    Route::get('/children', [ParentPortalController::class, 'children']);
                    Route::get('/children/{studentId}/attendance', [ParentPortalController::class, 'attendance'])->whereNumber('studentId');
                    Route::get('/children/{studentId}/grades', [ParentPortalController::class, 'grades'])->whereNumber('studentId');
                    Route::get('/children/{studentId}/report-cards', [ReportCardPortalController::class, 'guardian'])->whereNumber('studentId');
                    Route::post('/children/{studentId}/absence-requests', [ParentPortalController::class, 'requestAbsence'])->whereNumber('studentId');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher,school_treasurer,school_tu')
                ->prefix('academic')
                ->group(function (): void {
                    Route::get('/{resource}', [AcademicResourceController::class, 'index']);
                    Route::get('/{resource}/{id}', [AcademicResourceController::class, 'show'])->whereNumber('id');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,teacher,homeroom_teacher')
                ->group(function (): void {
                    Route::get('/attendance/sessions', [AttendanceController::class, 'index']);
                    Route::get('/assessments', [AssessmentController::class, 'assessments']);
                    Route::get('/assessment-components', [AssessmentController::class, 'components']);
                    Route::get('/schedule', [ScheduleController::class, 'index']);
                    Route::get('/staff-assignments', [StaffAssignmentController::class, 'index']);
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
                    Route::post('/assessments/{assessmentId}/lock-grades', [AssessmentController::class, 'lockGrades'])->whereNumber('assessmentId')->middleware(EnsureSchoolPermission::class.':academics.grades.lock');
                    Route::post('/grade-change-requests/{requestId}/review', [AssessmentController::class, 'reviewGradeChange'])->whereNumber('requestId')->middleware(EnsureSchoolPermission::class.':academics.grades.change_review');
                    Route::post('/schedule', [ScheduleController::class, 'create']);
                    Route::patch('/schedule/{id}', [ScheduleController::class, 'update'])->whereNumber('id');
                    Route::post('/schedule/{id}/publish', [ScheduleController::class, 'publish'])->whereNumber('id');
                    Route::post('/schedule/{id}/unpublish', [ScheduleController::class, 'unpublish'])->whereNumber('id');
                    Route::delete('/schedule/{id}', [ScheduleController::class, 'delete'])->whereNumber('id');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,school_tu')
                ->group(function (): void {
                    Route::get('/students', [PeopleController::class, 'students']);
                    Route::get('/student-transfers', [StudentLifecycleController::class, 'transfers']);
                    Route::get('/graduation-records', [StudentLifecycleController::class, 'graduationRecords']);
                    Route::get('/students/{id}', [PeopleController::class, 'showStudent'])->whereNumber('id');
                    Route::get('/staff', [PeopleController::class, 'staff']);
                    Route::get('/admission/periods', [AdmissionController::class, 'periods']);
                    Route::get('/admission/applications', [AdmissionController::class, 'applications']);
                    Route::get('/absence-requests', [AbsenceRequestController::class, 'index']);
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,school_tu,homeroom_teacher')
                ->group(function (): void {
                    Route::post('/students', [PeopleController::class, 'createStudent']);
                    Route::patch('/students/{id}', [PeopleController::class, 'updateStudent'])->whereNumber('id');
                    Route::post('/students/{id}/enrollments', [PeopleController::class, 'enrollStudent'])->whereNumber('id');
                    Route::post('/students/{id}/guardians', [PeopleController::class, 'linkGuardian'])->whereNumber('id');
                    Route::post('/students/{studentId}/promotion-cases', [StudentLifecycleController::class, 'createPromotion'])->whereNumber('studentId');
                    Route::post('/promotion-cases/{caseId}/review', [StudentLifecycleController::class, 'reviewPromotion'])->whereNumber('caseId');
                });

            Route::middleware(EnsureSchoolRole::class.':school_administrator,principal,vice_principal_curriculum,school_tu')
                ->group(function (): void {
                    Route::post('/staff', [PeopleController::class, 'createStaff']);
                    Route::post('/student-transfers', [StudentLifecycleController::class, 'createTransfer']);
                    Route::post('/student-transfers/{transferId}/review', [StudentLifecycleController::class, 'reviewTransfer'])->whereNumber('transferId');
                    Route::post('/graduation-records', [StudentLifecycleController::class, 'createGraduationRecord']);
                    Route::post('/graduation-records/{recordId}/approve', [StudentLifecycleController::class, 'approveGraduation'])->whereNumber('recordId');
                    Route::post('/admission/periods', [AdmissionController::class, 'createPeriod']);
                    Route::patch('/admission/periods/{periodId}/status', [AdmissionController::class, 'setPeriodStatus'])->whereNumber('periodId');
                    Route::post('/admission/applications', [AdmissionController::class, 'createApplication']);
                    Route::post('/admission/applications/{applicationId}/review', [AdmissionController::class, 'reviewApplication'])->whereNumber('applicationId');
                    Route::post('/portal/invitations', [PortalAccessController::class, 'invite']);
                    Route::post('/staff-assignments', [StaffAssignmentController::class, 'create']);
                    Route::delete('/staff-assignments/{id}', [StaffAssignmentController::class, 'deactivate'])->whereNumber('id');
                    Route::post('/absence-requests/{requestId}/review', [AbsenceRequestController::class, 'review'])->whereNumber('requestId');
                });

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

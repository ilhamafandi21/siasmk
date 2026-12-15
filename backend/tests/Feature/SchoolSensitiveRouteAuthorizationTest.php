<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSchoolPermission;
use Illuminate\Http\Request;
use Tests\TestCase;

class SchoolSensitiveRouteAuthorizationTest extends TestCase
{
    public function test_high_risk_school_routes_keep_their_permission_middleware(): void
    {
        $protectedRoutes = [
            ['GET', '/api/v1/school/finance/reports/trial-balance', 'finance.reports.view'],
            ['GET', '/api/v1/school/finance/reports/income-statement', 'finance.reports.view'],
            ['GET', '/api/v1/school/finance/reports/balance-sheet', 'finance.reports.view'],
            ['POST', '/api/v1/school/finance/fiscal-periods/1/close', 'finance.periods.close'],
            ['POST', '/api/v1/school/finance/journal-entries/1/post', 'finance.journals.post'],
            ['POST', '/api/v1/school/finance/payments', 'finance.payments.record'],
            ['POST', '/api/v1/school/finance/accounts', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/fiscal-periods', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/journal-entries', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/journal-entries/1/lines', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/invoices', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/payments/1/refunds', 'finance.operations.manage'],
            ['POST', '/api/v1/school/finance/refunds/1/review', 'finance.refunds.approve'],
            ['POST', '/api/v1/school/report-cards/1/approve', 'academics.report_cards.approve'],
            ['POST', '/api/v1/school/report-cards/1/publish', 'academics.report_cards.publish'],
            ['POST', '/api/v1/school/privacy/security-incidents', 'privacy.incidents.manage'],
            ['PATCH', '/api/v1/school/privacy/security-incidents/1', 'privacy.incidents.manage'],
            ['POST', '/api/v1/school/privacy/data-subject-requests', 'privacy.data_subject_requests.manage'],
            ['POST', '/api/v1/school/privacy/data-subject-requests/1/update', 'privacy.data_subject_requests.manage'],
            ['POST', '/api/v1/school/privacy/consents', 'privacy.consents.manage'],
            ['POST', '/api/v1/school/privacy/consents/1/withdraw', 'privacy.consents.manage'],
            ['POST', '/api/v1/school/privacy/whatsapp-consents', 'privacy.consents.manage'],
            ['POST', '/api/v1/school/privacy/whatsapp-consents/1/withdraw', 'privacy.consents.manage'],
            ['POST', '/api/v1/school/dapodik/jobs/1/apply', 'dapodik.import.apply'],
            ['POST', '/api/v1/school/inventory/procurement-requests/1/review', 'inventory.procurement.review'],
            ['POST', '/api/v1/school/hr/payroll-periods', 'hr.payroll.manage'],
            ['POST', '/api/v1/school/hr/payroll-runs', 'hr.payroll.manage'],
            ['POST', '/api/v1/school/hr/payroll-runs/1/submit', 'hr.payroll.manage'],
            ['POST', '/api/v1/school/hr/payroll-runs/1/approve', 'hr.payroll.approve'],
            ['POST', '/api/v1/school/hr/payroll-runs/1/paid', 'hr.payroll.mark_paid'],
            ['GET', '/api/v1/school/hr/contracts', 'hr.staff.manage'],
            ['POST', '/api/v1/school/hr/contracts', 'hr.staff.manage'],
            ['GET', '/api/v1/school/hr/leave-requests', 'hr.leave.manage'],
            ['POST', '/api/v1/school/hr/leave-requests', 'hr.leave.manage'],
            ['POST', '/api/v1/school/hr/leave-requests/1/review', 'hr.leave.manage'],
            ['GET', '/api/v1/school/hr/payroll-periods', 'hr.payroll.view'],
            ['GET', '/api/v1/school/hr/payroll-runs', 'hr.payroll.view'],
            ['POST', '/api/v1/school/curriculum', 'academics.curriculum.manage'],
            ['POST', '/api/v1/school/curriculum/1/submit', 'academics.curriculum.manage'],
            ['POST', '/api/v1/school/curriculum/1/review', 'academics.curriculum.manage'],
            ['POST', '/api/v1/school/curriculum/1/activate', 'academics.curriculum.activate'],
            ['GET', '/api/v1/school/assets', 'operations.assets.manage'],
            ['POST', '/api/v1/school/assets/categories', 'operations.assets.manage'],
            ['POST', '/api/v1/school/assets', 'operations.assets.manage'],
            ['POST', '/api/v1/school/assets/1/assignments', 'operations.assets.manage'],
            ['POST', '/api/v1/school/assets/assignments/1/return', 'operations.assets.manage'],
            ['POST', '/api/v1/school/assets/1/maintenance', 'operations.assets.manage'],
            ['GET', '/api/v1/school/inventory/items', 'operations.inventory.manage'],
            ['POST', '/api/v1/school/inventory/items', 'operations.inventory.manage'],
            ['POST', '/api/v1/school/inventory/items/1/transactions', 'operations.inventory.manage'],
            ['GET', '/api/v1/school/inventory/procurement-requests', 'operations.inventory.manage'],
            ['POST', '/api/v1/school/inventory/procurement-requests', 'operations.inventory.manage'],
            ['GET', '/api/v1/school/office/correspondence', 'operations.office.manage'],
            ['POST', '/api/v1/school/office/correspondence', 'operations.office.manage'],
            ['GET', '/api/v1/school/office/retention-policies', 'operations.office.manage'],
            ['POST', '/api/v1/school/office/retention-policies', 'operations.office.manage'],
            ['GET', '/api/v1/school/office/archive-documents', 'operations.archive.view'],
            ['POST', '/api/v1/school/office/archive-documents', 'operations.archive.manage'],
            ['GET', '/api/v1/school/office/archive-documents/1/download', 'operations.archive.view'],
            ['POST', '/api/v1/school/office/archive-documents/metadata', 'operations.archive.manage'],
            ['POST', '/api/v1/school/office/legal-holds', 'operations.archive.legal_holds.manage'],
            ['POST', '/api/v1/school/office/legal-holds/1/release', 'operations.archive.legal_holds.manage'],
            ['GET', '/api/v1/school/library/books', 'operations.library.manage'],
            ['POST', '/api/v1/school/library/books', 'operations.library.manage'],
            ['POST', '/api/v1/school/library/books/1/copies', 'operations.library.manage'],
            ['GET', '/api/v1/school/library/loans', 'operations.library.manage'],
            ['POST', '/api/v1/school/library/loans', 'operations.library.manage'],
            ['POST', '/api/v1/school/library/loans/1/return', 'operations.library.manage'],
        ];

        foreach ($protectedRoutes as [$method, $uri, $permission]) {
            $route = app('router')->getRoutes()->match(Request::create($uri, $method));
            $expectedMiddleware = EnsureSchoolPermission::class.':'.$permission;

            $this->assertContains(
                $expectedMiddleware,
                $route->gatherMiddleware(),
                sprintf('%s %s must require %s.', $method, $uri, $permission)
            );
        }
    }
}

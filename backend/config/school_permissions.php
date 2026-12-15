<?php

/*
|--------------------------------------------------------------------------
| School permission defaults
|--------------------------------------------------------------------------
|
| Permissions are additive across a user's active memberships in the current
| tenant. Unknown roles and permissions are denied. Tenant-specific overrides
| are stored in the tenant database and resolved by SchoolPermission.
|
*/

return [
    'roles' => [
        'school_administrator' => ['*'],
        'principal' => [
            'operations.assets.manage',
            'operations.inventory.manage',
            'operations.office.manage',
            'operations.archive.view',
            'operations.archive.manage',
            'operations.archive.legal_holds.manage',
            'operations.library.manage',

            'finance.reports.view',
            'finance.operations.manage',
            'finance.periods.close',
            'finance.refunds.approve',
            'dapodik.import.apply',
            'privacy.incidents.manage',
            'privacy.data_subject_requests.manage',
            'privacy.consents.manage',
            'hr.payroll.manage',
            'hr.payroll.approve',
            'academics.report_cards.approve',
            'academics.report_cards.publish',
            'academics.grades.lock',
            'academics.grades.change_review',
            'academics.curriculum.manage',
            'academics.curriculum.activate',
            'inventory.procurement.review',
        'operations.assets.manage',
        'operations.inventory.manage',
        'operations.office.manage',
        'operations.archive.view',
        'operations.archive.manage',
        'operations.archive.legal_holds.manage',
        'operations.library.manage',
        ],
        'school_treasurer' => [
            'operations.inventory.manage',

            'finance.reports.view',
            'finance.operations.manage',
            'finance.journals.post',
            'finance.payments.record',
            'finance.periods.close',
            'hr.payroll.manage',
            'hr.payroll.mark_paid',
        ],
        'school_tu' => ['inventory.procurement.review', 'operations.assets.manage', 'operations.inventory.manage', 'operations.office.manage', 'operations.archive.view', 'operations.archive.manage', 'operations.library.manage'],
        'school_tu_legacy_unused' => ['inventory.procurement.review'],
        'vice_principal_curriculum' => [
            'academics.curriculum.manage',
            'academics.report_cards.approve',
            'academics.report_cards.publish',
            'academics.grades.lock',
            'academics.grades.change_review',
        ],
        'teacher' => [],
        'homeroom_teacher' => [],
        'student' => [],
        'parent_guardian' => [],
    ],
    'catalog' => [
        'finance.reports.view',
        'finance.operations.manage',
        'finance.periods.close',
        'finance.journals.post',
        'finance.payments.record',
        'finance.refunds.approve',
        'dapodik.import.apply',
        'privacy.incidents.manage',
        'privacy.data_subject_requests.manage',
        'privacy.consents.manage',
        'hr.payroll.manage',
        'hr.payroll.approve',
        'hr.payroll.mark_paid',
        'academics.report_cards.approve',
        'academics.report_cards.publish',
        'academics.grades.lock',
        'academics.grades.change_review',
        'academics.curriculum.manage',
        'academics.curriculum.activate',
        'inventory.procurement.review',
    ],
];

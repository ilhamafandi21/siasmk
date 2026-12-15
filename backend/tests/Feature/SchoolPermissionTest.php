<?php

namespace Tests\Feature;

use App\Support\Authorization\SchoolPermission;
use Tests\TestCase;

class SchoolPermissionTest extends TestCase
{
    public function test_school_administrator_has_all_catalogued_permissions(): void
    {
        foreach (config('school_permissions.catalog') as $permission) {
            $this->assertTrue(SchoolPermission::allows(['school_administrator'], $permission));
        }
    }

    public function test_treasurer_can_post_journals_but_cannot_approve_refunds(): void
    {
        $this->assertTrue(SchoolPermission::allows(['school_treasurer'], 'finance.journals.post'));
        $this->assertFalse(SchoolPermission::allows(['school_treasurer'], 'finance.refunds.approve'));
    }

    public function test_principal_can_approve_refunds_but_cannot_record_payments(): void
    {
        $this->assertTrue(SchoolPermission::allows(['principal'], 'finance.refunds.approve'));
        $this->assertFalse(SchoolPermission::allows(['principal'], 'finance.payments.record'));
    }

    public function test_permissions_are_combined_across_membership_roles(): void
    {
        $this->assertTrue(SchoolPermission::allows(
            ['teacher', 'vice_principal_curriculum'],
            'academics.report_cards.publish'
        ));
    }

    public function test_payroll_management_is_limited_to_principal_and_treasurer_defaults(): void
    {
        $this->assertTrue(SchoolPermission::allows(['principal'], 'hr.payroll.manage'));
        $this->assertTrue(SchoolPermission::allows(['school_treasurer'], 'hr.payroll.manage'));
        $this->assertFalse(SchoolPermission::allows(['school_tu'], 'hr.payroll.manage'));
        $this->assertFalse(SchoolPermission::allows(['teacher'], 'hr.payroll.manage'));
    }

    public function test_curriculum_management_is_limited_to_curriculum_leadership_defaults(): void
    {
        $this->assertTrue(SchoolPermission::allows(['principal'], 'academics.curriculum.manage'));
        $this->assertTrue(SchoolPermission::allows(['vice_principal_curriculum'], 'academics.curriculum.manage'));
        $this->assertFalse(SchoolPermission::allows(['teacher'], 'academics.curriculum.manage'));
    }

    public function test_operational_permissions_follow_school_administration_roles(): void
    {
        foreach (['principal', 'school_tu'] as $role) {
            $this->assertTrue(SchoolPermission::allows([$role], 'operations.assets.manage'));
            $this->assertTrue(SchoolPermission::allows([$role], 'operations.office.manage'));
            $this->assertTrue(SchoolPermission::allows([$role], 'operations.archive.view'));
            $this->assertTrue(SchoolPermission::allows([$role], 'operations.library.manage'));
        }

        $this->assertTrue(SchoolPermission::allows(['school_treasurer'], 'operations.inventory.manage'));
        $this->assertFalse(SchoolPermission::allows(['teacher'], 'operations.assets.manage'));
        $this->assertFalse(SchoolPermission::allows(['school_tu'], 'operations.archive.legal_holds.manage'));
    }

    public function test_hr_permissions_separate_staff_leave_and_payroll_access(): void
    {
        $this->assertTrue(SchoolPermission::allows(['principal'], 'hr.staff.manage'));
        $this->assertTrue(SchoolPermission::allows(['school_tu'], 'hr.staff.manage'));
        $this->assertTrue(SchoolPermission::allows(['principal'], 'hr.leave.manage'));
        $this->assertTrue(SchoolPermission::allows(['school_tu'], 'hr.leave.manage'));
        $this->assertTrue(SchoolPermission::allows(['school_treasurer'], 'hr.payroll.view'));
        $this->assertFalse(SchoolPermission::allows(['school_tu'], 'hr.payroll.view'));
        $this->assertFalse(SchoolPermission::allows(['teacher'], 'hr.staff.manage'));
    }

    public function test_unknown_roles_and_permissions_are_denied(): void
    {
        $this->assertFalse(SchoolPermission::allows(['unknown_role'], 'finance.journals.post'));
        $this->assertFalse(SchoolPermission::allows(['school_administrator'], 'system.root_access'));
    }
    public function test_tenant_override_can_revoke_a_default_administrator_permission(): void
    {
        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            ['school_administrator'],
            'finance.payments.record',
            ['school_administrator' => false]
        ));
    }

    public function test_tenant_override_can_grant_a_catalogued_permission_to_a_role(): void
    {
        $this->assertTrue(SchoolPermission::allowsWithOverrides(
            ['teacher'],
            'finance.reports.view',
            ['teacher' => true]
        ));
    }

    public function test_an_explicit_deny_for_one_role_does_not_cancel_another_role_grant(): void
    {
        $this->assertTrue(SchoolPermission::allowsWithOverrides(
            ['school_administrator', 'school_treasurer'],
            'finance.journals.post',
            ['school_administrator' => false]
        ));
    }

    public function test_tenant_overrides_resolve_only_the_current_role_permission_pair(): void
    {
        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            ['teacher'],
            'finance.reports.view',
            []
        ));

        $this->assertTrue(SchoolPermission::allowsWithOverrides(
            ['teacher'],
            'finance.reports.view',
            ['teacher' => true]
        ));

        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            ['teacher'],
            'finance.reports.view',
            ['school_treasurer' => true]
        ));
    }

    public function test_explicit_false_override_is_not_treated_as_missing_override(): void
    {
        $permission = 'finance.payments.record';

        $this->assertTrue(SchoolPermission::allows(['school_administrator'], $permission));
        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            ['school_administrator'],
            $permission,
            ['school_administrator' => false]
        ));
    }


    public function test_empty_role_list_does_not_query_or_apply_tenant_overrides(): void
    {
        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            [],
            'finance.reports.view',
            ['school_administrator' => true]
        ));

        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            [],
            'finance.reports.view',
            []
        ));
    }

    public function test_override_resolution_rejects_permissions_outside_the_catalogue(): void
    {
        $this->assertFalse(SchoolPermission::allowsWithOverrides(
            ['school_administrator'],
            'system.root_access',
            ['school_administrator' => true]
        ));
    }

}

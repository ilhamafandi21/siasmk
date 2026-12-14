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

    public function test_unknown_roles_and_permissions_are_denied(): void
    {
        $this->assertFalse(SchoolPermission::allows(['unknown_role'], 'finance.journals.post'));
        $this->assertFalse(SchoolPermission::allows(['school_administrator'], 'system.root_access'));
    }
}

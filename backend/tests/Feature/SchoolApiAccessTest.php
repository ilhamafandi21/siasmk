<?php

namespace Tests\Feature;

use Tests\TestCase;

class SchoolApiAccessTest extends TestCase
{
    public function test_school_data_requires_authentication(): void
    {
        $this->getJson('/api/v1/school/students')
            ->assertUnauthorized();
    }

    public function test_school_context_requires_authentication(): void
    {
        $this->getJson('/api/v1/school/context')
            ->assertUnauthorized();
    }

    public function test_platform_admin_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/platform/status')
            ->assertUnauthorized();
    }
}

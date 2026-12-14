<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiSecurityTest extends TestCase
{
    public function test_authenticated_user_endpoint_rejects_anonymous_requests(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_school_tenant_routes_reject_anonymous_requests_before_tenant_resolution(): void
    {
        $this->withHeader('X-Tenant-Slug', 'not-a-real-tenant')
            ->getJson('/api/v1/school/context')
            ->assertUnauthorized();
    }

    public function test_platform_registration_review_requires_authentication(): void
    {
        $this->getJson('/api/v1/platform/tenant-registration-requests')->assertUnauthorized();
    }

    public function test_student_learning_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/school/student-portal/assignments')->assertUnauthorized();
        $this->getJson('/api/v1/school/student-portal/exams')->assertUnauthorized();
    }

    public function test_financial_reports_require_authentication(): void
    {
        $this->getJson('/api/v1/school/finance/reports/trial-balance')->assertUnauthorized();
        $this->getJson('/api/v1/school/finance/reports/income-statement')->assertUnauthorized();
        $this->getJson('/api/v1/school/finance/reports/balance-sheet')->assertUnauthorized();
    }

    public function test_account_session_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/auth/sessions')->assertUnauthorized();
        $this->deleteJson('/api/v1/auth/sessions/1')->assertUnauthorized();
        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'old-password',
            'new_password' => 'New-Strong-Password-123!',
            'new_password_confirmation' => 'New-Strong-Password-123!',
        ])->assertUnauthorized();
        $this->postJson('/api/v1/auth/mfa/setup')->assertUnauthorized();
        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => '123456'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/mfa/disable', ['current_password' => 'x', 'code' => '123456'])->assertUnauthorized();
    }

    public function test_password_recovery_endpoints_are_public_but_rate_limited_routes_validate_payloads(): void
    {
        $this->postJson('/api/v1/auth/password/forgot', [])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/auth/password/reset', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'token', 'password']);
    }

    public function test_public_school_registration_validates_slug_format(): void
    {
        $this->postJson('/api/v1/public/school-registration-requests', [
            'school_name' => 'SMK Test',
            'slug' => 'INVALID SLUG',
            'contact_name' => 'Test Contact',
            'contact_email' => 'contact@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors(['slug']);
    }

    public function test_payment_webhook_rejects_invalid_signature_before_tenant_lookup(): void
    {
        config(['services.payments.webhook_secret' => 'test-webhook-secret-for-feature-test']);

        $this->postJson('/api/v1/webhooks/payments/midtrans', [
            'event_id' => 'event-test-1',
            'event_type' => 'payment.settled',
            'tenant_slug' => 'not-a-real-tenant',
            'payment_reference' => 'payment-test-1',
            'amount' => 10000,
            'currency' => 'IDR',
            'status' => 'settled',
        ], ['X-Payment-Signature' => 'invalid-signature'])
            ->assertUnauthorized();
    }

    public function test_health_endpoint_is_public_and_reports_service_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'siasmk-api');
    }
}

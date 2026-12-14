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

<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantConnectionManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request, string $tenantSlug, TenantConnectionManager $connections, TenantContext $context): Response
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->where('status', 'active')->firstOrFail();
        $connections->connect($tenant);
        $context->set($tenant);
        try {
            $integration = DB::connection('tenant')->table('integration_connections')->where('provider', 'whatsapp_cloud_api')->first();
            abort_unless($integration, 404, 'WhatsApp integration not configured.');
            $credentials = json_decode(Crypt::decryptString($integration->credentials_encrypted), true);
            $mode = $request->query('hub.mode', $request->query('hub_mode'));
            $token = $request->query('hub.verify_token', $request->query('hub_verify_token'));
            $challenge = $request->query('hub.challenge', $request->query('hub_challenge'));
            abort_unless($mode === 'subscribe' && is_string($token) && hash_equals($credentials['verify_token'], $token), 403, 'Webhook verification failed.');
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        } finally {
            $context->clear();
            $connections->disconnect();
        }
    }

    public function receive(Request $request, string $tenantSlug, TenantConnectionManager $connections, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->where('status', 'active')->firstOrFail();
        $connections->connect($tenant);
        $context->set($tenant);
        try {
            $integration = DB::connection('tenant')->table('integration_connections')->where('provider', 'whatsapp_cloud_api')->first();
            abort_unless($integration, 404, 'WhatsApp integration not configured.');
            $credentials = json_decode(Crypt::decryptString($integration->credentials_encrypted), true);
            $signature = (string) $request->header('X-Hub-Signature-256');
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $credentials['app_secret']);
            abort_unless($signature !== '' && hash_equals($expected, $signature), 401, 'Invalid Meta webhook signature.');

            foreach ($request->input('entry', []) as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    foreach ($change['value']['statuses'] ?? [] as $status) {
                        $messageId = (string) ($status['id'] ?? '');
                        $deliveryStatus = (string) ($status['status'] ?? '');
                        if ($messageId === '' || !in_array($deliveryStatus, ['sent', 'delivered', 'read', 'failed'], true)) continue;
                        $occurredAt = isset($status['timestamp']) ? now()->setTimestamp((int) $status['timestamp']) : now();
                        DB::connection('tenant')->table('whatsapp_delivery_events')->insertOrIgnore([
                            'provider_message_id' => $messageId, 'delivery_status' => $deliveryStatus,
                            'occurred_at' => $occurredAt, 'provider_payload' => json_encode($status, JSON_THROW_ON_ERROR),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $update = ['status' => $deliveryStatus, 'updated_at' => now()];
                        if ($deliveryStatus === 'failed') $update['last_error'] = json_encode($status['errors'] ?? [], JSON_THROW_ON_ERROR);
                        DB::connection('tenant')->table('notification_outbox')->where('provider_message_id', $messageId)->update($update);
                    }
                }
            }

            $audit->record('school.communication.whatsapp_webhook_received', null, $tenant->id, 'whatsapp_delivery_events', null, ['entry_count' => count($request->input('entry', []))]);
            return response()->json(['status' => 'received']);
        } finally {
            $context->clear();
            $connections->disconnect();
        }
    }
}

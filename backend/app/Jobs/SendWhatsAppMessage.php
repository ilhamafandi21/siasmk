<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Support\Tenancy\TenantConnectionManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

final class SendWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [60, 300, 900];

    public function __construct(public int $tenantId, public int $outboxId) {}

    public function handle(TenantConnectionManager $connections, TenantContext $context): void
    {
        $tenant = Tenant::query()->whereKey($this->tenantId)->where('status', 'active')->firstOrFail();
        $connections->connect($tenant);
        $context->set($tenant);

        try {
            $message = DB::connection('tenant')->table('notification_outbox')->where('id', $this->outboxId)->first();
            if (!$message || in_array($message->status, ['sent', 'delivered', 'read'], true)) return;

            $payload = json_decode($message->payload, true) ?: [];
            $consent = DB::connection('tenant')->table('whatsapp_consents')
                ->where('recipient', $message->recipient)->where('purpose', $payload['purpose'] ?? '')
                ->where('status', 'granted')->exists();
            if (!$consent) {
                DB::connection('tenant')->table('notification_outbox')->where('id', $this->outboxId)->update([
                    'status' => 'failed', 'last_error' => 'No active consent at send time.', 'updated_at' => now(),
                ]);
                return;
            }

            $template = DB::connection('tenant')->table('notification_templates')
                ->where('channel', 'whatsapp')->where('template_key', $message->template_key)->where('status', 'approved')->first();
            if (!$template) throw new \RuntimeException('Approved WhatsApp template is no longer available.');

            $integration = DB::connection('tenant')->table('integration_connections')
                ->where('provider', 'whatsapp_cloud_api')->where('status', 'active')->first();
            if (!$integration) throw new \RuntimeException('WhatsApp Cloud API connection is not active.');
            $credentials = json_decode(Crypt::decryptString($integration->credentials_encrypted), true);

            DB::connection('tenant')->table('notification_outbox')->where('id', $this->outboxId)->update([
                'status' => 'processing', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now(),
            ]);

            $response = Http::withToken($credentials['access_token'])->timeout(20)->post(
                'https://graph.facebook.com/'.$credentials['api_version'].'/'.$credentials['phone_number_id'].'/messages',
                [
                    'messaging_product' => 'whatsapp',
                    'to' => $message->recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $template->provider_template_name,
                        'language' => ['code' => $template->locale],
                        'components' => $payload['components'] ?? [],
                    ],
                ]
            );

            if (!$response->successful()) throw new \RuntimeException('Meta Graph API returned HTTP '.$response->status().': '.substr($response->body(), 0, 1000));
            $providerMessageId = $response->json('messages.0.id');
            if (!$providerMessageId) throw new \RuntimeException('Meta Graph API response did not include a message ID.');

            DB::connection('tenant')->table('notification_outbox')->where('id', $this->outboxId)->update([
                'status' => 'sent', 'sent_at' => now(), 'provider_message_id' => $providerMessageId,
                'last_error' => null, 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            DB::connection('tenant')->table('notification_outbox')->where('id', $this->outboxId)->update([
                'status' => $this->attempts() >= $this->tries ? 'failed' : 'pending',
                'attempts' => $this->attempts(), 'last_error' => substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
            ]);
            throw $exception;
        } finally {
            $context->clear();
            $connections->disconnect();
        }
    }
}

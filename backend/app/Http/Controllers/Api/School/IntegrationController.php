<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Jobs\SendWhatsAppMessage;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class IntegrationController extends Controller
{
    public function whatsappConfig(): JsonResponse
    {
        $connection = DB::connection('tenant')->table('integration_connections')->where('provider', 'whatsapp_cloud_api')->first();
        if (!$connection) return response()->json(['configured' => false]);
        $credentials = json_decode(Crypt::decryptString($connection->credentials_encrypted), true);
        return response()->json([
            'configured' => true, 'status' => $connection->status, 'verified_at' => $connection->verified_at,
            'phone_number_id' => $credentials['phone_number_id'] ?? null,
            'api_version' => $credentials['api_version'] ?? null,
        ]);
    }

    public function configureWhatsapp(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'phone_number_id' => ['required', 'string', 'max:80'],
            'access_token' => ['required', 'string', 'min:20', 'max:4000'],
            'app_secret' => ['required', 'string', 'min:20', 'max:500'],
            'verify_token' => ['required', 'string', 'min:12', 'max:255'],
            'api_version' => ['required', 'regex:/^v[0-9]+\\.[0-9]+$/'],
        ]);
        $encrypted = Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
        DB::connection('tenant')->table('integration_connections')->updateOrInsert(
            ['provider' => 'whatsapp_cloud_api'],
            ['credentials_encrypted' => $encrypted, 'settings' => '{}', 'status' => 'configured',
                'verified_at' => null, 'configured_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );
        $audit->record('school.integration.whatsapp_configured', $request->user()->id, $context->id(), 'integration_connections', 'whatsapp_cloud_api', ['phone_number_id' => $data['phone_number_id']], $request);
        return response()->json(['message' => 'WhatsApp Cloud API credentials stored encrypted.']);
    }

    public function verifyWhatsapp(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $connection = DB::connection('tenant')->table('integration_connections')->where('provider', 'whatsapp_cloud_api')->first();
        abort_unless($connection, 404, 'WhatsApp integration is not configured.');
        $credentials = json_decode(Crypt::decryptString($connection->credentials_encrypted), true);
        $url = 'https://graph.facebook.com/'.$credentials['api_version'].'/'.$credentials['phone_number_id'];
        $response = Http::withToken($credentials['access_token'])->timeout(15)->get($url, ['fields' => 'id,display_phone_number,verified_name']);
        abort_unless($response->successful(), 502, 'Meta Graph API connection test failed.');
        DB::connection('tenant')->table('integration_connections')->where('id', $connection->id)->update(['status' => 'active', 'verified_at' => now(), 'updated_at' => now()]);
        $audit->record('school.integration.whatsapp_verified', $request->user()->id, $context->id(), 'integration_connections', 'whatsapp_cloud_api', ['phone_number_id' => $credentials['phone_number_id']], $request);
        return response()->json(['status' => 'active', 'account' => $response->json()]);
    }

    public function createWhatsappTemplate(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'template_key' => ['required', 'string', 'max:100'],
            'locale' => ['required', 'string', 'max:12'],
            'provider_template_name' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:5000'],
        ]);
        $id = DB::connection('tenant')->table('notification_templates')->insertGetId($data + [
            'channel' => 'whatsapp', 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.communication.whatsapp_template_created', $request->user()->id, $context->id(), 'notification_templates', (string) $id, ['template_key' => $data['template_key']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('notification_templates')->where('id', $id)->first()], 201);
    }

    public function approveWhatsappTemplate(Request $request, int $templateId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('notification_templates')->where('id', $templateId)
            ->where('channel', 'whatsapp')->where('status', 'draft')
            ->whereNotNull('provider_template_name')->update(['status' => 'approved', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Draft WhatsApp template not found.');
        $audit->record('school.communication.whatsapp_template_approved', $request->user()->id, $context->id(), 'notification_templates', (string) $templateId, [], $request);
        return response()->json(['message' => 'Template marked approved after external Meta approval.']);
    }

    public function enqueueWhatsapp(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'regex:/^\\+[1-9][0-9]{7,14}$/'],
            'purpose' => ['required', 'string', 'max:120'],
            'template_key' => ['required', 'string', 'max:100'],
            'components' => ['sometimes', 'array'],
        ]);
        $connection = DB::connection('tenant')->table('integration_connections')->where('provider', 'whatsapp_cloud_api')->where('status', 'active')->exists();
        abort_unless($connection, 422, 'WhatsApp integration must be configured and verified first.');
        $consent = DB::connection('tenant')->table('whatsapp_consents')->where('recipient', $data['recipient'])
            ->where('purpose', $data['purpose'])->where('status', 'granted')->exists();
        abort_unless($consent, 403, 'Active WhatsApp opt-in is required for this recipient and purpose.');
        $template = DB::connection('tenant')->table('notification_templates')->where('channel', 'whatsapp')
            ->where('template_key', $data['template_key'])->where('status', 'approved')->first();
        abort_unless($template, 422, 'Approved WhatsApp template not found.');

        $payload = ['purpose' => $data['purpose'], 'components' => $data['components'] ?? []];
        $id = DB::connection('tenant')->table('notification_outbox')->insertGetId([
            'channel' => 'whatsapp', 'recipient' => $data['recipient'], 'template_key' => $data['template_key'],
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => 'pending', 'attempts' => 0,
            'scheduled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        SendWhatsAppMessage::dispatch($context->id(), $id);
        $audit->record('school.communication.whatsapp_queued', $request->user()->id, $context->id(), 'notification_outbox', (string) $id, ['template_key' => $data['template_key']], $request);
        return response()->json(['data' => ['id' => $id, 'status' => 'pending']], 202);
    }

    public function outbox(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('notification_outbox')->where('channel', 'whatsapp')->orderByDesc('id');
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }
}

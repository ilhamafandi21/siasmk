<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantConnectionManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PaymentWebhookController extends Controller
{
    public function handle(Request $request, string $provider, TenantConnectionManager $connections, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $secret = (string) config('services.payments.webhook_secret');
        abort_if($secret === '', 503, 'Payment webhook is not configured.');
        $raw = $request->getContent();
        $signature = (string) $request->header('X-Payment-Signature');
        $expected = hash_hmac('sha256', $raw, $secret);
        abort_unless($signature !== '' && hash_equals($expected, $signature), 401, 'Invalid payment webhook signature.');

        $payload = $request->json()->all();
        validator($payload, [
            'event_id' => ['required', 'string', 'max:150'], 'event_type' => ['required', 'string', 'max:80'],
            'tenant_slug' => ['required', 'string', 'max:100'], 'payment_reference' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'], 'currency' => ['required', 'string', 'size:3'],
            'status' => ['required', 'in:settled,failed'],
        ])->validate();

        $tenant = Tenant::query()->where('slug', $payload['tenant_slug'])->where('status', 'active')->first();
        abort_unless($tenant, 404, 'Tenant not found.');

        try {
            $connections->connect($tenant);
            $context->set($tenant);
            $result = DB::connection('tenant')->transaction(function () use ($payload, $provider): string {
                $inserted = DB::connection('tenant')->table('payment_webhook_events')->insertOrIgnore([
                    'provider' => $provider, 'event_id' => $payload['event_id'], 'event_type' => $payload['event_type'],
                    'processing_status' => 'received', 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($inserted === 0) return 'duplicate';

                $payment = DB::connection('tenant')->table('payment_transactions')
                    ->where('provider', $provider)->where('provider_reference', $payload['payment_reference'])
                    ->lockForUpdate()->first();
                abort_unless($payment, 404, 'Payment reference not found.');
                $amountMatches = abs(round((float) $payment->amount, 2) - round((float) $payload['amount'], 2)) < 0.005;
                abort_unless($amountMatches && $payment->currency === strtoupper($payload['currency']), 422, 'Payment amount or currency mismatch.');

                if ($payload['status'] === 'settled' && $payment->status !== 'settled') {
                    $invoice = DB::connection('tenant')->table('student_invoices')->where('id', $payment->student_invoice_id)->lockForUpdate()->first();
                    $paid = (float) $invoice->amount_paid + (float) $payment->amount;
                    abort_if($paid > (float) $invoice->total_amount + 0.005, 422, 'Payment would overpay the invoice.');
                    DB::connection('tenant')->table('payment_transactions')->where('id', $payment->id)->update(['status' => 'settled', 'settled_at' => now(), 'updated_at' => now()]);
                    DB::connection('tenant')->table('student_invoices')->where('id', $invoice->id)->update([
                        'amount_paid' => $paid, 'status' => $paid + 0.005 >= (float) $invoice->total_amount ? 'paid' : 'partially_paid',
                        'updated_at' => now(),
                    ]);
                } elseif ($payload['status'] === 'failed' && $payment->status === 'pending') {
                    DB::connection('tenant')->table('payment_transactions')->where('id', $payment->id)->update(['status' => 'failed', 'updated_at' => now()]);
                }

                DB::connection('tenant')->table('payment_webhook_events')->where('provider', $provider)->where('event_id', $payload['event_id'])->update([
                    'processing_status' => 'processed', 'processed_at' => now(), 'updated_at' => now(),
                ]);
                return 'processed';
            });
            $audit->record('school.finance.payment_webhook_'.$result, null, $tenant->id, 'payment_webhook_events', (string) $payload['event_id'], ['provider' => $provider, 'status' => $payload['status']]);
            return response()->json(['status' => $result]);
        } catch (Throwable $exception) {
            report($exception);
            throw $exception;
        } finally {
            $context->clear();
            $connections->disconnect();
        }
    }
}

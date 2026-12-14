<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceController extends Controller
{
    public function accounts(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('chart_of_accounts')->orderBy('code')->paginate(100));
    }

    public function createAccount(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', 'in:asset,liability,equity,revenue,expense'],
            'normal_balance' => ['required', 'in:debit,credit'],
            'parent_id' => ['nullable', 'integer', 'exists:tenant.chart_of_accounts,id'],
            'is_control_account' => ['sometimes', 'boolean'],
        ]);
        try {
            $id = DB::connection('tenant')->table('chart_of_accounts')->insertGetId($data + [
                'is_control_account' => $data['is_control_account'] ?? false, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') throw ValidationException::withMessages(['code' => ['Account code already exists.']]);
            throw $exception;
        }
        $audit->record('school.finance.account_created', $request->user()->id, $context->id(), 'chart_of_accounts', (string) $id, ['code' => $data['code']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('chart_of_accounts')->where('id', $id)->first()], 201);
    }

    public function fiscalPeriods(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('fiscal_periods')->orderByDesc('starts_on')->paginate(50));
    }

    public function createFiscalPeriod(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on']]);
        $overlap = DB::connection('tenant')->table('fiscal_periods')->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists();
        abort_if($overlap, 422, 'Fiscal period overlaps an existing period.');
        $id = DB::connection('tenant')->table('fiscal_periods')->insertGetId($data + ['status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.finance.fiscal_period_created', $request->user()->id, $context->id(), 'fiscal_periods', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('fiscal_periods')->where('id', $id)->first()], 201);
    }

    public function closeFiscalPeriod(Request $request, int $periodId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $period = DB::connection('tenant')->table('fiscal_periods')->where('id', $periodId)->where('status', 'open')->first();
        abort_if(!$period, 404, 'Open fiscal period not found.');
        abort_if(DB::connection('tenant')->table('journal_entries')->where('fiscal_period_id', $periodId)->where('status', 'draft')->exists(), 409, 'All journal entries must be posted or cancelled before closing the period.');
        DB::connection('tenant')->table('fiscal_periods')->where('id', $periodId)->update(['status' => 'closed', 'closed_by' => $request->user()->id, 'closed_at' => now(), 'updated_at' => now()]);
        $audit->record('school.finance.fiscal_period_closed', $request->user()->id, $context->id(), 'fiscal_periods', (string) $periodId, [], $request);
        return response()->json(['message' => 'Fiscal period closed.']);
    }

    public function journalEntries(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('journal_entries')->orderByDesc('entry_date')->orderByDesc('id');
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createJournalEntry(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'fiscal_period_id' => ['required', 'integer', 'exists:tenant.fiscal_periods,id'],
            'entry_number' => ['required', 'string', 'max:60'], 'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'], 'source_type' => ['nullable', 'string', 'max:60'],
            'source_id' => ['nullable', 'string', 'max:80'],
        ]);
        $period = DB::connection('tenant')->table('fiscal_periods')->where('id', $data['fiscal_period_id'])->where('status', 'open')->first();
        abort_unless($period, 422, 'Fiscal period is not open.');
        abort_unless($data['entry_date'] >= $period->starts_on && $data['entry_date'] <= $period->ends_on, 422, 'Journal date is outside the fiscal period.');
        $id = DB::connection('tenant')->table('journal_entries')->insertGetId($data + ['status' => 'draft', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.finance.journal_created', $request->user()->id, $context->id(), 'journal_entries', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('journal_entries')->where('id', $id)->first()], 201);
    }

    public function addJournalLine(Request $request, int $entryId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:tenant.chart_of_accounts,id'],
            'debit' => ['sometimes', 'numeric', 'min:0'], 'credit' => ['sometimes', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $debit = (float) ($data['debit'] ?? 0); $credit = (float) ($data['credit'] ?? 0);
        abort_unless(($debit > 0 && $credit == 0) || ($credit > 0 && $debit == 0), 422, 'A journal line must be debit or credit, not both.');
        $id = DB::connection('tenant')->transaction(function () use ($entryId, $data, $debit, $credit): int {
            $entry = DB::connection('tenant')->table('journal_entries')->where('id', $entryId)->lockForUpdate()->first();
            abort_if(!$entry || $entry->status !== 'draft', 404, 'Draft journal entry not found.');
            abort_unless(DB::connection('tenant')->table('chart_of_accounts')->where('id', $data['account_id'])->where('is_active', true)->exists(), 422, 'Account is inactive.');
            return DB::connection('tenant')->table('journal_lines')->insertGetId([
                'journal_entry_id' => $entryId, 'account_id' => $data['account_id'], 'debit' => $debit, 'credit' => $credit,
                'description' => $data['description'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $audit->record('school.finance.journal_line_added', $request->user()->id, $context->id(), 'journal_lines', (string) $id, ['entry_id' => $entryId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('journal_lines')->where('id', $id)->first()], 201);
    }

    public function postJournalEntry(Request $request, int $entryId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $totals = DB::connection('tenant')->transaction(function () use ($entryId, $request): object {
            $entry = DB::connection('tenant')->table('journal_entries')->where('id', $entryId)->lockForUpdate()->first();
            abort_if(!$entry || $entry->status !== 'draft', 404, 'Draft journal entry not found.');
            $period = DB::connection('tenant')->table('fiscal_periods')->where('id', $entry->fiscal_period_id)->where('status', 'open')->first();
            abort_unless($period && $entry->entry_date >= $period->starts_on && $entry->entry_date <= $period->ends_on, 409, 'Fiscal period is closed or journal date is outside the period.');
            $sum = DB::connection('tenant')->table('journal_lines')->where('journal_entry_id', $entryId)->selectRaw('COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')->first();
            abort_if((float) $sum->debit_total <= 0 || abs((float) $sum->debit_total - (float) $sum->credit_total) > 0.005, 422, 'Journal entry is not balanced.');
            DB::connection('tenant')->table('journal_entries')->where('id', $entryId)->update(['status' => 'posted', 'posted_by' => $request->user()->id, 'posted_at' => now(), 'updated_at' => now()]);
            return $sum;
        });
        $audit->record('school.finance.journal_posted', $request->user()->id, $context->id(), 'journal_entries', (string) $entryId, ['debit_total' => $totals->debit_total, 'credit_total' => $totals->credit_total], $request);
        return response()->json(['message' => 'Journal entry posted.', 'totals' => $totals]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('student_invoices')->join('students', 'students.id', '=', 'student_invoices.student_id')
            ->select('student_invoices.*', 'students.student_number', 'students.full_name')->orderByDesc('student_invoices.id');
        if ($request->filled('status')) $query->where('student_invoices.status', $request->string('status')->toString());
        if ($request->filled('student_id')) $query->where('student_invoices.student_id', (int) $request->query('student_id'));
        return response()->json($query->paginate(50));
    }

    public function createInvoice(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'], 'academic_year_id' => ['nullable', 'integer', 'exists:tenant.academic_years,id'],
            'invoice_number' => ['required', 'string', 'max:60'], 'issued_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:issued_on'], 'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.fee_item_id' => ['nullable', 'integer', 'exists:tenant.fee_items,id'],
            'lines.*.description' => ['required', 'string', 'max:180'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);
        $total = array_reduce($data['lines'], fn ($sum, $line) => $sum + ((float) $line['quantity'] * (float) $line['unit_price']), 0.0);
        abort_if($total <= 0, 422, 'Invoice total must be greater than zero.');
        $id = DB::connection('tenant')->transaction(function () use ($data, $total, $request): int {
            $invoiceId = DB::connection('tenant')->table('student_invoices')->insertGetId([
                'student_id' => $data['student_id'], 'academic_year_id' => $data['academic_year_id'] ?? null,
                'invoice_number' => $data['invoice_number'], 'issued_on' => $data['issued_on'], 'due_on' => $data['due_on'] ?? null,
                'total_amount' => $total, 'amount_paid' => 0, 'status' => 'issued', 'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['lines'] as $line) {
                DB::connection('tenant')->table('student_invoice_lines')->insert([
                    'student_invoice_id' => $invoiceId, 'fee_item_id' => $line['fee_item_id'] ?? null,
                    'description' => $line['description'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'],
                    'line_total' => (float) $line['quantity'] * (float) $line['unit_price'], 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $invoiceId;
        });
        $audit->record('school.finance.invoice_created', $request->user()->id, $context->id(), 'student_invoices', (string) $id, ['student_id' => $data['student_id'], 'total_amount' => $total], $request);
        return response()->json(['data' => DB::connection('tenant')->table('student_invoices')->where('id', $id)->first()], 201);
    }

    public function recordPayment(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'student_invoice_id' => ['required', 'integer', 'exists:tenant.student_invoices,id'],
            'provider_reference' => ['required', 'string', 'max:120'], 'idempotency_key' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'], 'payment_method' => ['required', 'string', 'max:40'],
        ]);
        try {
            $id = DB::connection('tenant')->transaction(function () use ($data, $request): int {
                $invoice = DB::connection('tenant')->table('student_invoices')->where('id', $data['student_invoice_id'])->lockForUpdate()->first();
                abort_if(!$invoice || $invoice->status === 'paid', 404, 'Outstanding invoice not found.');
                $balance = (float) $invoice->total_amount - (float) $invoice->amount_paid;
                abort_if((float) $data['amount'] > $balance + 0.005, 422, 'Payment exceeds outstanding invoice balance.');
                $paymentId = DB::connection('tenant')->table('payment_transactions')->insertGetId([
                    'student_invoice_id' => $invoice->id, 'provider' => 'manual',
                    'provider_reference' => $data['provider_reference'], 'idempotency_key' => $data['idempotency_key'],
                    'amount' => $data['amount'], 'currency' => 'IDR', 'payment_method' => $data['payment_method'],
                    'status' => 'settled', 'settled_at' => now(), 'provider_payload' => '{}',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $paid = (float) $invoice->amount_paid + (float) $data['amount'];
                DB::connection('tenant')->table('student_invoices')->where('id', $invoice->id)->update([
                    'amount_paid' => $paid, 'status' => $paid + 0.005 >= (float) $invoice->total_amount ? 'paid' : 'partially_paid', 'updated_at' => now(),
                ]);
                return $paymentId;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') throw ValidationException::withMessages(['idempotency_key' => ['Payment reference or idempotency key already processed.']]);
            throw $exception;
        }
        $audit->record('school.finance.payment_recorded', $request->user()->id, $context->id(), 'payment_transactions', (string) $id, ['invoice_id' => $data['student_invoice_id'], 'amount' => $data['amount']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('payment_transactions')->where('id', $id)->first()], 201);
    }

    public function requestRefund(Request $request, int $paymentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['refund_reference' => ['required', 'string', 'max:120'], 'amount' => ['required', 'numeric', 'gt:0'], 'reason' => ['required', 'string', 'max:255']]);
        $id = DB::connection('tenant')->transaction(function () use ($paymentId, $data, $request): int {
            $payment = DB::connection('tenant')->table('payment_transactions')->where('id', $paymentId)->where('status', 'settled')->lockForUpdate()->first();
            abort_if(!$payment, 404, 'Settled payment not found.');
            $reserved = (float) DB::connection('tenant')->table('payment_refunds')->where('payment_transaction_id', $paymentId)->whereIn('status', ['requested', 'approved', 'completed'])->sum('amount');
            abort_if($reserved + (float) $data['amount'] > (float) $payment->amount + 0.005, 422, 'Refund exceeds available settled amount.');
            return DB::connection('tenant')->table('payment_refunds')->insertGetId($data + [
                'payment_transaction_id' => $paymentId, 'status' => 'requested', 'requested_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $audit->record('school.finance.refund_requested', $request->user()->id, $context->id(), 'payment_refunds', (string) $id, ['payment_id' => $paymentId, 'amount' => $data['amount']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('payment_refunds')->where('id', $id)->first()], 201);
    }

    public function reviewRefund(Request $request, int $refundId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);
        $updated = DB::connection('tenant')->table('payment_refunds')->where('id', $refundId)->where('status', 'requested')->update([
            'status' => $data['decision'], 'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Requested refund not found.');
        $audit->record('school.finance.refund_reviewed', $request->user()->id, $context->id(), 'payment_refunds', (string) $refundId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Refund request reviewed.']);
    }

    public function trialBalance(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $rows = $this->postedAccountBalances(null, $filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $totalDebit = round((float) $rows->sum('debit_balance'), 2);
        $totalCredit = round((float) $rows->sum('credit_balance'), 2);
        return response()->json([
            'data' => $rows,
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit, 'balanced' => abs($totalDebit - $totalCredit) < 0.01],
            'filters' => $filters,
        ]);
    }

    public function incomeStatement(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $rows = $this->postedAccountBalances(['revenue', 'expense'], $filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $revenue = $rows->where('account_type', 'revenue')->sum('credit_balance') - $rows->where('account_type', 'revenue')->sum('debit_balance');
        $expenses = $rows->where('account_type', 'expense')->sum('debit_balance') - $rows->where('account_type', 'expense')->sum('credit_balance');
        return response()->json([
            'data' => $rows,
            'totals' => [
                'revenue' => round((float) $revenue, 2),
                'expenses' => round((float) $expenses, 2),
                'net_income' => round((float) ($revenue - $expenses), 2),
            ],
            'filters' => $filters,
        ]);
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        $filters = $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = $filters['as_of'] ?? now()->toDateString();
        $rows = $this->postedAccountBalances(['asset', 'liability', 'equity'], null, $asOf);
        $assets = $rows->where('account_type', 'asset')->sum('debit_balance') - $rows->where('account_type', 'asset')->sum('credit_balance');
        $liabilities = $rows->where('account_type', 'liability')->sum('credit_balance') - $rows->where('account_type', 'liability')->sum('debit_balance');
        $equity = $rows->where('account_type', 'equity')->sum('credit_balance') - $rows->where('account_type', 'equity')->sum('debit_balance');
        return response()->json([
            'data' => $rows,
            'totals' => [
                'assets' => round((float) $assets, 2),
                'liabilities' => round((float) $liabilities, 2),
                'equity' => round((float) $equity, 2),
                'liabilities_and_equity' => round((float) ($liabilities + $equity), 2),
                'difference_before_closing_entries' => round((float) ($assets - $liabilities - $equity), 2),
            ],
            'as_of' => $asOf,
            'note' => 'Neraca ini belum memasukkan laba/rugi berjalan sebagai akun laba ditahan kecuali jurnal penutupan sudah dibukukan.',
        ]);
    }

    private function postedAccountBalances(?array $types, ?string $dateFrom, ?string $dateTo)
    {
        $query = DB::connection('tenant')->table('chart_of_accounts as accounts')
            ->leftJoin('journal_lines as lines', 'lines.account_id', '=', 'accounts.id')
            ->leftJoin('journal_entries as entries', function ($join) use ($dateFrom, $dateTo): void {
                $join->on('entries.id', '=', 'lines.journal_entry_id')
                    ->where('entries.status', '=', 'posted');
                if ($dateFrom) $join->where('entries.entry_date', '>=', $dateFrom);
                if ($dateTo) $join->where('entries.entry_date', '<=', $dateTo);
            })
            ->where('accounts.is_active', true)
            ->when($types, fn ($builder) => $builder->whereIn('accounts.account_type', $types))
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.account_type', 'accounts.normal_balance')
            ->orderBy('accounts.code')
            ->select([
                'accounts.id', 'accounts.code', 'accounts.name',
                'accounts.account_type', 'accounts.normal_balance',
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN entries.id IS NOT NULL THEN lines.debit ELSE 0 END), 0) AS total_debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN entries.id IS NOT NULL THEN lines.credit ELSE 0 END), 0) AS total_credit');

        return $query->get()->map(function ($row): array {
            $debit = round((float) $row->total_debit, 2);
            $credit = round((float) $row->total_credit, 2);
            $netDebit = round($debit - $credit, 2);
            return [
                'id' => (int) $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'account_type' => $row->account_type,
                'normal_balance' => $row->normal_balance,
                'total_debit' => $debit,
                'total_credit' => $credit,
                'debit_balance' => max($netDebit, 0),
                'credit_balance' => max(-$netDebit, 0),
            ];
        });
    }

}

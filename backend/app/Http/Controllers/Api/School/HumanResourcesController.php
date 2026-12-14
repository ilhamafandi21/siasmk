<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HumanResourcesController extends Controller
{
    public function contracts(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('staff_contracts')
            ->join('staff_profiles', 'staff_profiles.id', '=', 'staff_contracts.staff_profile_id')
            ->select('staff_contracts.*', 'staff_profiles.employee_number', 'staff_profiles.full_name')
            ->orderByDesc('staff_contracts.starts_on')->paginate(50));
    }

    public function createContract(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['required', 'integer', 'exists:tenant.staff_profiles,id'],
            'contract_type' => ['required', 'in:permanent,fixed_term,part_time,contractor'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $id = DB::connection('tenant')->table('staff_contracts')->insertGetId($data + ['status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.hr.contract_created', $request->user()->id, $context->id(), 'staff_contracts', (string) $id, ['staff_profile_id' => $data['staff_profile_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('staff_contracts')->where('id', $id)->first()], 201);
    }

    public function payrollPeriods(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('payroll_periods')->orderByDesc('starts_on')->paginate(50));
    }

    public function createPayrollPeriod(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'payment_date' => ['nullable', 'date', 'after_or_equal:ends_on'],
        ]);
        $overlap = DB::connection('tenant')->table('payroll_periods')->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists();
        abort_if($overlap, 422, 'Payroll period overlaps an existing period.');
        $id = DB::connection('tenant')->table('payroll_periods')->insertGetId($data + ['status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.hr.payroll_period_created', $request->user()->id, $context->id(), 'payroll_periods', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('payroll_periods')->where('id', $id)->first()], 201);
    }

    public function createPayrollRun(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(count(array_intersect($roles, ['school_administrator', 'school_treasurer'])) > 0, 403, 'Payroll preparation requires Treasurer or School Administrator role.');
        $data = $request->validate([
            'payroll_period_id' => ['required', 'integer', 'exists:tenant.payroll_periods,id'],
            'run_number' => ['required', 'string', 'max:60'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.staff_profile_id' => ['required', 'integer', 'exists:tenant.staff_profiles,id'],
            'items.*.base_salary' => ['required', 'numeric', 'min:0'],
            'items.*.earnings' => ['sometimes', 'array'],
            'items.*.earnings.*.name' => ['required_with:items.*.earnings', 'string', 'max:120'],
            'items.*.earnings.*.amount' => ['required_with:items.*.earnings', 'numeric', 'min:0'],
            'items.*.deductions' => ['sometimes', 'array'],
            'items.*.deductions.*.name' => ['required_with:items.*.deductions', 'string', 'max:120'],
            'items.*.deductions.*.amount' => ['required_with:items.*.deductions', 'numeric', 'min:0'],
        ]);
        abort_unless(DB::connection('tenant')->table('payroll_periods')->where('id', $data['payroll_period_id'])->where('status', 'open')->exists(), 422, 'Payroll period is not open.');

        $totals = ['gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0];
        $id = DB::connection('tenant')->transaction(function () use ($data, $request, &$totals): int {
            $runId = DB::connection('tenant')->table('payroll_runs')->insertGetId([
                'payroll_period_id' => $data['payroll_period_id'], 'run_number' => $data['run_number'],
                'status' => 'draft', 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['items'] as $item) {
                $earnings = $item['earnings'] ?? [];
                $deductions = $item['deductions'] ?? [];
                $gross = (float) $item['base_salary'];
                foreach ($earnings as $earning) $gross += (float) $earning['amount'];
                $deductionTotal = 0.0;
                foreach ($deductions as $deduction) $deductionTotal += (float) $deduction['amount'];
                $net = $gross - $deductionTotal;
                abort_if($net < 0, 422, 'Payroll net amount cannot be negative.');
                DB::connection('tenant')->table('payroll_items')->insert([
                    'payroll_run_id' => $runId, 'staff_profile_id' => $item['staff_profile_id'],
                    'base_salary' => $item['base_salary'], 'gross_amount' => $gross,
                    'deductions_amount' => $deductionTotal, 'net_amount' => $net,
                    'breakdown' => json_encode(['earnings' => $earnings, 'deductions' => $deductions], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $totals['gross'] += $gross;
                $totals['deductions'] += $deductionTotal;
                $totals['net'] += $net;
            }
            DB::connection('tenant')->table('payroll_runs')->where('id', $runId)->update([
                'total_gross' => $totals['gross'], 'total_deductions' => $totals['deductions'],
                'total_net' => $totals['net'], 'updated_at' => now(),
            ]);
            return $runId;
        });
        $audit->record('school.hr.payroll_run_created', $request->user()->id, $context->id(), 'payroll_runs', (string) $id, ['totals' => $totals], $request);
        return response()->json(['data' => DB::connection('tenant')->table('payroll_runs')->where('id', $id)->first()], 201);
    }

    public function payrollRuns(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('payroll_runs')->orderByDesc('id')->paginate(50));
    }

    public function submitPayrollRun(Request $request, int $runId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $updated = DB::connection('tenant')->table('payroll_runs')->where('id', $runId)->where('status', 'draft')->update(['status' => 'review', 'updated_at' => now()]);
        abort_if(!$updated, 404, 'Draft payroll run not found.');
        $audit->record('school.hr.payroll_run_submitted', $request->user()->id, $context->id(), 'payroll_runs', (string) $runId, [], $request);
        return response()->json(['message' => 'Payroll run submitted for approval.']);
    }

    public function approvePayrollRun(Request $request, int $runId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(in_array('principal', $roles, true) || in_array('school_administrator', $roles, true), 403, 'Only the Principal or School Administrator may approve payroll.');
        $updated = DB::connection('tenant')->table('payroll_runs')->where('id', $runId)->where('status', 'review')->update([
            'status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Payroll run awaiting approval not found.');
        $audit->record('school.hr.payroll_run_approved', $request->user()->id, $context->id(), 'payroll_runs', (string) $runId, [], $request);
        return response()->json(['message' => 'Payroll run approved.']);
    }

    public function markPayrollPaid(Request $request, int $runId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $roles = $request->user()->tenantMemberships()->where('tenant_id', $context->id())->where('status', 'active')->pluck('role_key')->all();
        abort_unless(in_array('school_treasurer', $roles, true) || in_array('school_administrator', $roles, true), 403, 'Only the Treasurer or School Administrator may mark payroll paid.');
        $data = $request->validate(['paid_on' => ['required', 'date']]);
        $updated = DB::connection('tenant')->table('payroll_runs')->where('id', $runId)->where('status', 'approved')->update([
            'status' => 'paid', 'paid_by' => $request->user()->id, 'paid_at' => $data['paid_on'], 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Approved payroll run not found.');
        $audit->record('school.hr.payroll_run_paid', $request->user()->id, $context->id(), 'payroll_runs', (string) $runId, ['paid_on' => $data['paid_on']], $request);
        return response()->json(['message' => 'Payroll run marked as paid.']);
    }

    public function leaveRequests(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('staff_leave_requests')
            ->join('staff_profiles', 'staff_profiles.id', '=', 'staff_leave_requests.staff_profile_id')
            ->select('staff_leave_requests.*', 'staff_profiles.employee_number', 'staff_profiles.full_name')
            ->orderByDesc('staff_leave_requests.id');
        if ($request->filled('status')) $query->where('staff_leave_requests.status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createLeaveRequest(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['required', 'integer', 'exists:tenant.staff_profiles,id'],
            'leave_type' => ['required', 'in:annual,sick,permission,maternity,other'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $id = DB::connection('tenant')->table('staff_leave_requests')->insertGetId($data + ['status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.hr.leave_requested', $request->user()->id, $context->id(), 'staff_leave_requests', (string) $id, ['staff_profile_id' => $data['staff_profile_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('staff_leave_requests')->where('id', $id)->first()], 201);
    }

    public function reviewLeaveRequest(Request $request, int $leaveId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['nullable', 'string', 'max:2000']]);
        $updated = DB::connection('tenant')->table('staff_leave_requests')->where('id', $leaveId)->where('status', 'pending')->update([
            'status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null, 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Pending leave request not found.');
        $audit->record('school.hr.leave_reviewed', $request->user()->id, $context->id(), 'staff_leave_requests', (string) $leaveId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Leave request reviewed.']);
    }
}

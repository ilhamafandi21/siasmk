<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AssetInventoryController extends Controller
{
    public function assets(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('assets')
            ->leftJoin('asset_categories', 'asset_categories.id', '=', 'assets.asset_category_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'assets.room_id')
            ->select('assets.*', 'asset_categories.name as category_name', 'rooms.name as room_name')
            ->orderBy('assets.asset_tag')->paginate(50));
    }

    public function createAssetCategory(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'], 'name' => ['required', 'string', 'max:120'],
            'depreciation_method' => ['sometimes', 'in:none,straight_line,declining_balance'],
            'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
        ]);
        $id = DB::connection('tenant')->table('asset_categories')->insertGetId($data + [
            'depreciation_method' => $data['depreciation_method'] ?? 'none', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.asset.category_created', $request->user()->id, $context->id(), 'asset_categories', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('asset_categories')->where('id', $id)->first()], 201);
    }

    public function createAsset(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'asset_tag' => ['required', 'string', 'max:60'], 'asset_category_id' => ['required', 'integer', 'exists:tenant.asset_categories,id'],
            'name' => ['required', 'string', 'max:180'], 'serial_number' => ['nullable', 'string', 'max:100'],
            'purchased_on' => ['nullable', 'date'], 'purchase_cost' => ['sometimes', 'numeric', 'min:0'],
            'room_id' => ['nullable', 'integer', 'exists:tenant.rooms,id'], 'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $id = DB::connection('tenant')->table('assets')->insertGetId($data + [
            'purchase_cost' => $data['purchase_cost'] ?? 0, 'current_book_value' => $data['purchase_cost'] ?? 0,
            'condition_status' => 'good', 'lifecycle_status' => 'available', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.asset.created', $request->user()->id, $context->id(), 'assets', (string) $id, ['asset_tag' => $data['asset_tag']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('assets')->where('id', $id)->first()], 201);
    }

    public function assignAsset(Request $request, int $assetId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'staff_profile_id' => ['nullable', 'integer', 'exists:tenant.staff_profiles,id'],
            'room_id' => ['nullable', 'integer', 'exists:tenant.rooms,id'],
            'assigned_on' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless(!empty($data['staff_profile_id']) || !empty($data['room_id']), 422, 'An assignee or room is required.');
        $id = DB::connection('tenant')->transaction(function () use ($assetId, $data, $request): int {
            $asset = DB::connection('tenant')->table('assets')->where('id', $assetId)->lockForUpdate()->first();
            abort_if(!$asset || $asset->lifecycle_status !== 'available', 409, 'Asset is not available.');
            $assignmentId = DB::connection('tenant')->table('asset_assignments')->insertGetId($data + [
                'asset_id' => $assetId, 'assigned_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::connection('tenant')->table('assets')->where('id', $assetId)->update(['lifecycle_status' => 'assigned', 'room_id' => $data['room_id'] ?? null, 'updated_at' => now()]);
            return $assignmentId;
        });
        $audit->record('school.asset.assigned', $request->user()->id, $context->id(), 'asset_assignments', (string) $id, ['asset_id' => $assetId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('asset_assignments')->where('id', $id)->first()], 201);
    }

    public function returnAsset(Request $request, int $assignmentId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $assignment = DB::connection('tenant')->table('asset_assignments')->where('id', $assignmentId)->whereNull('returned_on')->first();
        abort_if(!$assignment, 404, 'Active asset assignment not found.');
        DB::connection('tenant')->transaction(function () use ($assignment): void {
            DB::connection('tenant')->table('asset_assignments')->where('id', $assignment->id)->update(['returned_on' => now()->toDateString(), 'updated_at' => now()]);
            DB::connection('tenant')->table('assets')->where('id', $assignment->asset_id)->update(['lifecycle_status' => 'available', 'room_id' => null, 'updated_at' => now()]);
        });
        $audit->record('school.asset.returned', $request->user()->id, $context->id(), 'asset_assignments', (string) $assignmentId, ['asset_id' => $assignment->asset_id], $request);
        return response()->json(['message' => 'Asset returned.']);
    }

    public function inventoryItems(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('inventory_items')->orderBy('name')->paginate(100));
    }

    public function createInventoryItem(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:60'], 'name' => ['required', 'string', 'max:180'],
            'unit' => ['required', 'string', 'max:30'], 'reorder_level' => ['sometimes', 'numeric', 'min:0'],
            'average_unit_cost' => ['sometimes', 'numeric', 'min:0'],
        ]);
        $id = DB::connection('tenant')->table('inventory_items')->insertGetId($data + [
            'quantity_on_hand' => 0, 'reorder_level' => $data['reorder_level'] ?? 0,
            'average_unit_cost' => $data['average_unit_cost'] ?? 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.inventory.item_created', $request->user()->id, $context->id(), 'inventory_items', (string) $id, ['sku' => $data['sku']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('inventory_items')->where('id', $id)->first()], 201);
    }

    public function stockTransaction(Request $request, int $itemId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'transaction_type' => ['required', 'in:receipt,issue,adjustment_in,adjustment_out'],
            'quantity' => ['required', 'numeric', 'gt:0'], 'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'reference_type' => ['nullable', 'string', 'max:60'], 'reference_id' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $id = DB::connection('tenant')->transaction(function () use ($itemId, $data, $request): int {
            $item = DB::connection('tenant')->table('inventory_items')->where('id', $itemId)->lockForUpdate()->first();
            abort_if(!$item || !$item->is_active, 404, 'Active inventory item not found.');
            $current = (float) $item->quantity_on_hand;
            $quantity = (float) $data['quantity'];
            $incoming = in_array($data['transaction_type'], ['receipt', 'adjustment_in'], true);
            $newQuantity = $incoming ? $current + $quantity : $current - $quantity;
            abort_if($newQuantity < -0.0005, 422, 'Insufficient stock.');
            $newCost = (float) $item->average_unit_cost;
            if ($data['transaction_type'] === 'receipt' && isset($data['unit_cost'])) {
                $newCost = (($current * $newCost) + ($quantity * (float) $data['unit_cost'])) / max($newQuantity, 0.0001);
            }
            $transactionId = DB::connection('tenant')->table('inventory_transactions')->insertGetId([
                'inventory_item_id' => $itemId, 'transaction_type' => $data['transaction_type'],
                'quantity' => $quantity, 'unit_cost' => $data['unit_cost'] ?? null,
                'reference_type' => $data['reference_type'] ?? null, 'reference_id' => $data['reference_id'] ?? null,
                'notes' => $data['notes'] ?? null, 'performed_by' => $request->user()->id,
                'performed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::connection('tenant')->table('inventory_items')->where('id', $itemId)->update([
                'quantity_on_hand' => $newQuantity, 'average_unit_cost' => $newCost, 'updated_at' => now(),
            ]);
            return $transactionId;
        });
        $audit->record('school.inventory.stock_transaction', $request->user()->id, $context->id(), 'inventory_transactions', (string) $id, ['item_id' => $itemId, 'type' => $data['transaction_type'], 'quantity' => $data['quantity']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('inventory_transactions')->where('id', $id)->first()], 201);
    }

    public function procurementRequests(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('procurement_requests')->orderByDesc('id')->paginate(50));
    }

    public function createProcurementRequest(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'request_number' => ['required', 'string', 'max:60'], 'title' => ['required', 'string', 'max:180'],
            'justification' => ['required', 'string', 'min:10', 'max:5000'], 'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_name' => ['required', 'string', 'max:180'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit' => ['required', 'string', 'max:30'], 'lines.*.estimated_unit_cost' => ['required', 'numeric', 'min:0'],
        ]);
        $id = DB::connection('tenant')->transaction(function () use ($data, $request): int {
            $requestId = DB::connection('tenant')->table('procurement_requests')->insertGetId([
                'request_number' => $data['request_number'], 'title' => $data['title'], 'justification' => $data['justification'],
                'status' => 'submitted', 'requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['lines'] as $line) DB::connection('tenant')->table('procurement_request_lines')->insert($line + [
                'procurement_request_id' => $requestId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            return $requestId;
        });
        $audit->record('school.procurement.request_submitted', $request->user()->id, $context->id(), 'procurement_requests', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('procurement_requests')->where('id', $id)->first()], 201);
    }

    public function reviewProcurementRequest(Request $request, int $requestId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['nullable', 'string', 'max:2000']]);
        $updated = DB::connection('tenant')->table('procurement_requests')->where('id', $requestId)->where('status', 'submitted')->update([
            'status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null, 'updated_at' => now(),
        ]);
        abort_if(!$updated, 404, 'Submitted procurement request not found.');
        $audit->record('school.procurement.request_reviewed', $request->user()->id, $context->id(), 'procurement_requests', (string) $requestId, ['decision' => $data['decision']], $request);
        return response()->json(['message' => 'Procurement request reviewed.']);
    }

    public function createMaintenanceOrder(Request $request, int $assetId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'], 'description' => ['required', 'string', 'max:5000'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'], 'reported_on' => ['required', 'date'],
        ]);
        abort_unless(DB::connection('tenant')->table('assets')->where('id', $assetId)->exists(), 404, 'Asset not found.');
        $id = DB::connection('tenant')->table('maintenance_work_orders')->insertGetId($data + [
            'asset_id' => $assetId, 'priority' => $data['priority'] ?? 'normal', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('tenant')->table('assets')->where('id', $assetId)->update(['lifecycle_status' => 'maintenance', 'updated_at' => now()]);
        $audit->record('school.asset.maintenance_created', $request->user()->id, $context->id(), 'maintenance_work_orders', (string) $id, ['asset_id' => $assetId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('maintenance_work_orders')->where('id', $id)->first()], 201);
    }
}

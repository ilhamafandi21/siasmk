<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('asset_categories', function (Blueprint $table): void {
            $table->id(); $table->string('code', 40)->unique(); $table->string('name', 120);
            $table->string('depreciation_method', 30)->default('none'); $table->unsignedSmallInteger('useful_life_months')->nullable(); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('assets', function (Blueprint $table): void {
            $table->id(); $table->string('asset_tag', 60)->unique();
            $table->foreignId('asset_category_id')->constrained('asset_categories')->restrictOnDelete();
            $table->string('name', 180); $table->string('serial_number', 100)->nullable();
            $table->date('purchased_on')->nullable(); $table->decimal('purchase_cost', 16, 2)->default(0);
            $table->decimal('current_book_value', 16, 2)->default(0); $table->string('condition_status', 30)->default('good');
            $table->string('lifecycle_status', 30)->default('available');
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->text('notes')->nullable(); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('asset_assignments', function (Blueprint $table): void {
            $table->id(); $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('staff_profile_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->date('assigned_on'); $table->date('returned_on')->nullable(); $table->unsignedBigInteger('assigned_by');
            $table->text('notes')->nullable(); $table->timestampsTz(); $table->index(['asset_id', 'returned_on']);
        });
        Schema::connection('tenant')->create('inventory_items', function (Blueprint $table): void {
            $table->id(); $table->string('sku', 60)->unique(); $table->string('name', 180); $table->string('unit', 30);
            $table->decimal('quantity_on_hand', 16, 3)->default(0); $table->decimal('reorder_level', 16, 3)->default(0);
            $table->decimal('average_unit_cost', 16, 2)->default(0); $table->boolean('is_active')->default(true); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('inventory_transactions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('transaction_type', 24); $table->decimal('quantity', 16, 3); $table->decimal('unit_cost', 16, 2)->nullable();
            $table->string('reference_type', 60)->nullable(); $table->string('reference_id', 80)->nullable();
            $table->text('notes')->nullable(); $table->unsignedBigInteger('performed_by'); $table->timestampTz('performed_at')->useCurrent();
            $table->timestampsTz(); $table->index(['inventory_item_id', 'performed_at']);
        });
        Schema::connection('tenant')->create('procurement_requests', function (Blueprint $table): void {
            $table->id(); $table->string('request_number', 60)->unique(); $table->string('title', 180);
            $table->text('justification'); $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('requested_by'); $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable(); $table->text('review_note')->nullable(); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('procurement_request_lines', function (Blueprint $table): void {
            $table->id(); $table->foreignId('procurement_request_id')->constrained('procurement_requests')->cascadeOnDelete();
            $table->string('item_name', 180); $table->decimal('quantity', 16, 3); $table->string('unit', 30);
            $table->decimal('estimated_unit_cost', 16, 2); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('maintenance_work_orders', function (Blueprint $table): void {
            $table->id(); $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('title', 180); $table->text('description'); $table->string('priority', 20)->default('normal');
            $table->string('status', 24)->default('open'); $table->unsignedBigInteger('assigned_to')->nullable();
            $table->decimal('actual_cost', 16, 2)->nullable(); $table->date('reported_on'); $table->date('completed_on')->nullable(); $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('maintenance_work_orders');
        Schema::connection('tenant')->dropIfExists('procurement_request_lines');
        Schema::connection('tenant')->dropIfExists('procurement_requests');
        Schema::connection('tenant')->dropIfExists('inventory_transactions');
        Schema::connection('tenant')->dropIfExists('inventory_items');
        Schema::connection('tenant')->dropIfExists('asset_assignments');
        Schema::connection('tenant')->dropIfExists('assets');
        Schema::connection('tenant')->dropIfExists('asset_categories');
    }
};

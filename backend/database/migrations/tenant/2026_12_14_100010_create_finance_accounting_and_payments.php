<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('chart_of_accounts', function (Blueprint $table): void {
            $table->id(); $table->string('code', 30)->unique(); $table->string('name', 160);
            $table->string('account_type', 20); $table->string('normal_balance', 8);
            $table->foreignId('parent_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->boolean('is_control_account')->default(false); $table->boolean('is_active')->default(true); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('fiscal_periods', function (Blueprint $table): void {
            $table->id(); $table->string('name', 60); $table->date('starts_on'); $table->date('ends_on');
            $table->string('status', 20)->default('open'); $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable(); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('journal_entries', function (Blueprint $table): void {
            $table->id(); $table->foreignId('fiscal_period_id')->constrained('fiscal_periods')->restrictOnDelete();
            $table->string('entry_number', 60)->unique(); $table->date('entry_date'); $table->string('description', 255);
            $table->string('source_type', 60)->nullable(); $table->string('source_id', 80)->nullable();
            $table->string('status', 20)->default('draft'); $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('posted_by')->nullable(); $table->timestampTz('posted_at')->nullable();
            $table->timestampsTz(); $table->index(['entry_date', 'status']);
        });
        Schema::connection('tenant')->create('journal_lines', function (Blueprint $table): void {
            $table->id(); $table->foreignId('journal_entry_id')->constrained('journal_entries')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->decimal('debit', 16, 2)->default(0); $table->decimal('credit', 16, 2)->default(0);
            $table->string('description', 255)->nullable(); $table->timestampsTz(); $table->index('account_id');
        });
        Schema::connection('tenant')->create('fee_items', function (Blueprint $table): void {
            $table->id(); $table->string('code', 40)->unique(); $table->string('name', 160);
            $table->string('fee_type', 40); $table->decimal('default_amount', 16, 2);
            $table->boolean('is_recurring')->default(false); $table->boolean('is_active')->default(true); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('student_invoices', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('invoice_number', 60)->unique(); $table->date('issued_on'); $table->date('due_on')->nullable();
            $table->decimal('total_amount', 16, 2); $table->decimal('amount_paid', 16, 2)->default(0);
            $table->string('status', 20)->default('issued'); $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by'); $table->timestampsTz(); $table->index(['student_id', 'status']);
        });
        Schema::connection('tenant')->create('student_invoice_lines', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_invoice_id')->constrained('student_invoices')->cascadeOnDelete();
            $table->foreignId('fee_item_id')->nullable()->constrained('fee_items')->nullOnDelete();
            $table->string('description', 180); $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 16, 2); $table->decimal('line_total', 16, 2); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('payment_transactions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_invoice_id')->constrained('student_invoices')->restrictOnDelete();
            $table->string('provider', 40); $table->string('provider_reference', 120)->unique();
            $table->string('idempotency_key', 120)->unique(); $table->decimal('amount', 16, 2);
            $table->string('currency', 3)->default('IDR'); $table->string('payment_method', 40)->nullable();
            $table->string('status', 24)->default('pending'); $table->timestampTz('settled_at')->nullable();
            $table->jsonb('provider_payload')->default('{}'); $table->timestampsTz();
        });
        Schema::connection('tenant')->create('payment_webhook_events', function (Blueprint $table): void {
            $table->id(); $table->string('provider', 40); $table->string('event_id', 150); $table->string('event_type', 80);
            $table->string('processing_status', 24)->default('received'); $table->text('failure_reason')->nullable();
            $table->timestampTz('processed_at')->nullable(); $table->timestampsTz(); $table->unique(['provider', 'event_id']);
        });
        Schema::connection('tenant')->create('payment_refunds', function (Blueprint $table): void {
            $table->id(); $table->foreignId('payment_transaction_id')->constrained('payment_transactions')->restrictOnDelete();
            $table->string('refund_reference', 120)->unique(); $table->decimal('amount', 16, 2);
            $table->string('reason', 255); $table->string('status', 24)->default('requested');
            $table->unsignedBigInteger('requested_by'); $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable(); $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('payment_refunds');
        Schema::connection('tenant')->dropIfExists('payment_webhook_events');
        Schema::connection('tenant')->dropIfExists('payment_transactions');
        Schema::connection('tenant')->dropIfExists('student_invoice_lines');
        Schema::connection('tenant')->dropIfExists('student_invoices');
        Schema::connection('tenant')->dropIfExists('fee_items');
        Schema::connection('tenant')->dropIfExists('journal_lines');
        Schema::connection('tenant')->dropIfExists('journal_entries');
        Schema::connection('tenant')->dropIfExists('fiscal_periods');
        Schema::connection('tenant')->dropIfExists('chart_of_accounts');
    }
};

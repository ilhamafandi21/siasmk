<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('staff_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->string('contract_type', 30);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('base_salary', 16, 2)->default(0);
            $table->string('status', 24)->default('active');
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('staff_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->string('leave_type', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('payroll_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('payment_date')->nullable();
            $table->string('status', 24)->default('open');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('payroll_components', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('component_type', 16);
            $table->string('calculation_type', 20)->default('fixed');
            $table->decimal('default_amount', 16, 2)->default(0);
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->string('run_number', 60)->unique();
            $table->string('status', 24)->default('draft');
            $table->decimal('total_gross', 16, 2)->default(0);
            $table->decimal('total_deductions', 16, 2)->default(0);
            $table->decimal('total_net', 16, 2)->default(0);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('payroll_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->decimal('base_salary', 16, 2);
            $table->decimal('gross_amount', 16, 2);
            $table->decimal('deductions_amount', 16, 2);
            $table->decimal('net_amount', 16, 2);
            $table->jsonb('breakdown')->default('{}');
            $table->timestampsTz();
            $table->unique(['payroll_run_id', 'staff_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('payroll_items');
        Schema::connection('tenant')->dropIfExists('payroll_runs');
        Schema::connection('tenant')->dropIfExists('payroll_components');
        Schema::connection('tenant')->dropIfExists('payroll_periods');
        Schema::connection('tenant')->dropIfExists('staff_leave_requests');
        Schema::connection('tenant')->dropIfExists('staff_contracts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('student_promotion_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('from_academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('to_academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('target_class_id')->constrained('academic_classes')->restrictOnDelete();
            $table->string('status', 32)->default('pending_homeroom');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('homeroom_reviewed_by')->nullable();
            $table->timestampTz('homeroom_reviewed_at')->nullable();
            $table->text('homeroom_note')->nullable();
            $table->unsignedBigInteger('vice_principal_reviewed_by')->nullable();
            $table->timestampTz('vice_principal_reviewed_at')->nullable();
            $table->text('vice_principal_note')->nullable();
            $table->unsignedBigInteger('principal_reviewed_by')->nullable();
            $table->timestampTz('principal_reviewed_at')->nullable();
            $table->text('principal_note')->nullable();
            $table->timestampsTz();
            $table->unique(['student_id', 'from_academic_year_id', 'to_academic_year_id']);
        });

        Schema::connection('tenant')->create('student_transfer_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('transfer_direction', 16);
            $table->string('other_school_name', 180);
            $table->string('other_school_npsn', 20)->nullable();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained('academic_classes')->nullOnDelete();
            $table->date('effective_date');
            $table->string('reason', 80);
            $table->text('notes')->nullable();
            $table->text('review_note')->nullable();
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('graduation_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('decision', 24)->default('pending');
            $table->date('graduated_on')->nullable();
            $table->string('certificate_number', 80)->nullable()->unique();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->unique(['student_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('graduation_records');
        Schema::connection('tenant')->dropIfExists('student_transfer_records');
        Schema::connection('tenant')->dropIfExists('student_promotion_cases');
    }
};

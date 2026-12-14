<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('report_cards', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_class_id')->constrained('academic_classes')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->string('status', 24)->default('draft');
            $table->jsonb('attendance_summary')->default('{}');
            $table->text('homeroom_note')->nullable(); $table->text('vice_principal_note')->nullable(); $table->text('principal_note')->nullable();
            $table->unsignedBigInteger('generated_by');
            $table->unsignedBigInteger('reviewed_by')->nullable(); $table->timestampTz('reviewed_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable(); $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('published_by')->nullable(); $table->timestampTz('published_at')->nullable();
            $table->timestampsTz(); $table->unique(['student_id', 'semester_id']);
        });
        Schema::connection('tenant')->create('report_card_subjects', function (Blueprint $table): void {
            $table->id(); $table->foreignId('report_card_id')->constrained('report_cards')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->decimal('final_score', 7, 2)->nullable(); $table->string('grade_label', 12)->nullable();
            $table->text('teacher_note')->nullable(); $table->timestampsTz(); $table->unique(['report_card_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('report_card_subjects');
        Schema::connection('tenant')->dropIfExists('report_cards');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('admission_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->date('opens_on');
            $table->date('closes_on');
            $table->string('status', 24)->default('draft');
            $table->jsonb('selection_configuration')->default('{}');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('admission_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods')->restrictOnDelete();
            $table->string('registration_number', 60)->unique();
            $table->string('applicant_name', 180);
            $table->string('national_student_number', 30)->nullable();
            $table->string('origin_school', 180)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->jsonb('application_data')->default('{}');
            $table->decimal('selection_score', 8, 2)->nullable();
            $table->string('status', 30)->default('submitted');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['admission_period_id', 'status']);
        });

        Schema::connection('tenant')->create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('teacher_staff_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->date('attendance_date');
            $table->string('session_type', 30)->default('daily');
            $table->string('status', 24)->default('open');
            $table->string('qr_token_hash', 255)->nullable();
            $table->timestampTz('qr_expires_at')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('allowed_radius_meters')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestampsTz();
            $table->index(['academic_class_id', 'attendance_date']);
        });

        Schema::connection('tenant')->create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('attendance_status', 24)->default('present');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->string('recording_method', 24)->default('manual');
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->text('note')->nullable();
            $table->timestampsTz();
            $table->unique(['attendance_session_id', 'student_id']);
        });

        Schema::connection('tenant')->create('absence_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason_type', 30);
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('assessment_components', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('component_type', 40);
            $table->decimal('weight_percent', 5, 2);
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('assessment_component_id')->nullable()->constrained('assessment_components')->nullOnDelete();
            $table->string('title', 180);
            $table->string('assessment_type', 40);
            $table->date('assessment_date')->nullable();
            $table->decimal('maximum_score', 7, 2)->default(100);
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('assessment_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('score', 7, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('graded_by')->nullable();
            $table->timestampTz('graded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['assessment_id', 'student_id']);
        });

        Schema::connection('tenant')->create('grade_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_score_id')->constrained('assessment_scores')->cascadeOnDelete();
            $table->decimal('previous_score', 7, 2)->nullable();
            $table->decimal('requested_score', 7, 2);
            $table->text('reason');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('grade_change_requests');
        Schema::connection('tenant')->dropIfExists('assessment_scores');
        Schema::connection('tenant')->dropIfExists('assessments');
        Schema::connection('tenant')->dropIfExists('assessment_components');
        Schema::connection('tenant')->dropIfExists('absence_requests');
        Schema::connection('tenant')->dropIfExists('attendance_records');
        Schema::connection('tenant')->dropIfExists('attendance_sessions');
        Schema::connection('tenant')->dropIfExists('admission_applications');
        Schema::connection('tenant')->dropIfExists('admission_periods');
    }
};

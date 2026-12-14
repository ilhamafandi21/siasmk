<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('school_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('npsn', 20)->nullable()->unique();
            $table->string('legal_name', 180);
            $table->string('display_name', 180)->nullable();
            $table->string('school_level', 30)->default('SMK');
            $table->string('status', 30)->default('active');
            $table->string('address', 255)->nullable();
            $table->string('village', 120)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('city_regency', 120)->nullable();
            $table->string('province', 120)->nullable();
            $table->string('postal_code', 12)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('website', 190)->nullable();
            $table->string('timezone', 60)->default('Asia/Jakarta');
            $table->jsonb('settings')->default('{}');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_number', 50)->unique();
            $table->string('full_name', 180);
            $table->string('employment_status', 30)->default('active');
            $table->string('staff_type', 30)->default('teacher');
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->date('joined_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('students', function (Blueprint $table): void {
            $table->id();
            $table->string('student_number', 50)->unique();
            $table->string('national_student_number', 30)->nullable()->unique();
            $table->string('full_name', 180);
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 120)->nullable();
            $table->string('religion', 40)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('status', 30)->default('applicant');
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::connection('tenant')->create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name', 180);
            $table->string('national_identity_number', 30)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('student_guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->string('relationship', 30);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('portal_access_enabled')->default(false);
            $table->timestampsTz();
            $table->unique(['student_id', 'guardian_id']);
        });

        Schema::connection('tenant')->create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('academic_class_id')->nullable()->constrained('academic_classes')->nullOnDelete();
            $table->string('enrollment_status', 30)->default('active');
            $table->date('enrolled_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 80)->nullable();
            $table->timestampsTz();
            $table->unique(['student_id', 'academic_year_id']);
        });

        Schema::connection('tenant')->create('curriculum_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('reference_code', 80)->nullable();
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('status', 24)->default('draft');
            $table->jsonb('configuration')->default('{}');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('timetable_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('days_per_week')->default(5);
            $table->string('shift_name', 80)->nullable();
            $table->string('status', 24)->default('draft');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('timetable_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('timetable_template_id')->constrained('timetable_templates')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_number');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('period_type', 30)->default('lesson');
            $table->string('label', 80)->nullable();
            $table->timestampsTz();
            $table->unique(['timetable_template_id', 'period_number']);
        });

        Schema::connection('tenant')->create('timetable_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('teacher_staff_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->unsignedSmallInteger('day_of_week');
            $table->unsignedSmallInteger('period_number');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('status', 24)->default('draft');
            $table->timestampsTz();
            $table->index(['academic_year_id', 'day_of_week', 'period_number']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('timetable_entries');
        Schema::connection('tenant')->dropIfExists('timetable_periods');
        Schema::connection('tenant')->dropIfExists('timetable_templates');
        Schema::connection('tenant')->dropIfExists('curriculum_versions');
        Schema::connection('tenant')->dropIfExists('student_enrollments');
        Schema::connection('tenant')->dropIfExists('student_guardians');
        Schema::connection('tenant')->dropIfExists('guardians');
        Schema::connection('tenant')->dropIfExists('students');
        Schema::connection('tenant')->dropIfExists('staff_profiles');
        Schema::connection('tenant')->dropIfExists('school_profiles');
    }
};

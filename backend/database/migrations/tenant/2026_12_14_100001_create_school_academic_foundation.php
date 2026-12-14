<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('organization_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('organization_units')->nullOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 180);
            $table->string('unit_type', 40);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('study_programs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 180);
            $table->string('competency_group', 120)->nullable();
            $table->string('curriculum_reference', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 40);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->string('status', 24)->default('planned');
            $table->timestampsTz();
            $table->unique(['name']);
        });

        Schema::connection('tenant')->create('semesters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('term_number');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 24)->default('planned');
            $table->timestampsTz();
            $table->unique(['academic_year_id', 'term_number']);
        });

        Schema::connection('tenant')->create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 180);
            $table->string('subject_group', 40)->nullable();
            $table->unsignedSmallInteger('default_weekly_hours')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('room_type', 40)->default('classroom');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('academic_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs')->nullOnDelete();
            $table->foreignId('default_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('grade_level');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestampsTz();
            $table->unique(['academic_year_id', 'name']);
        });

        Schema::connection('tenant')->create('school_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('title', 180);
            $table->string('event_type', 40);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_school_day')->default(false);
            $table->text('description')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('school_calendar_events');
        Schema::connection('tenant')->dropIfExists('academic_classes');
        Schema::connection('tenant')->dropIfExists('rooms');
        Schema::connection('tenant')->dropIfExists('subjects');
        Schema::connection('tenant')->dropIfExists('semesters');
        Schema::connection('tenant')->dropIfExists('academic_years');
        Schema::connection('tenant')->dropIfExists('study_programs');
        Schema::connection('tenant')->dropIfExists('organization_units');
    }
};

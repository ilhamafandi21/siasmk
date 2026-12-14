<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->table('curriculum_versions', function (Blueprint $table): void {
            $table->unsignedBigInteger('vice_principal_reviewed_by')->nullable();
            $table->timestampTz('vice_principal_reviewed_at')->nullable();
            $table->text('vice_principal_note')->nullable();
            $table->text('principal_note')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->timestampTz('activated_at')->nullable();
        });

        Schema::connection('tenant')->create('staff_class_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('assignment_type', 24)->default('subject');
            $table->string('status', 24)->default('active');
            $table->timestampsTz();
            $table->unique(['staff_profile_id', 'academic_year_id', 'academic_class_id', 'subject_id'], 'staff_class_subject_unique');
            $table->index(['academic_class_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('staff_class_assignments');
        Schema::connection('tenant')->table('curriculum_versions', function (Blueprint $table): void {
            $table->dropColumn(['vice_principal_reviewed_by', 'vice_principal_reviewed_at', 'vice_principal_note', 'principal_note', 'activated_by', 'activated_at']);
        });
    }
};

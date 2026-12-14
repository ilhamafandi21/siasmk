<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->table('admission_periods', function (Blueprint $table): void {
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs')->nullOnDelete();
            $table->string('selection_method', 30)->default('manual');
        });

        Schema::connection('tenant')->table('admission_applications', function (Blueprint $table): void {
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->text('review_note')->nullable();
        });

        Schema::connection('tenant')->create('portal_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('account_type', 24);
            $table->unsignedBigInteger('target_id');
            $table->string('token_hash', 255);
            $table->string('status', 24)->default('pending');
            $table->timestampTz('expires_at');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('claimed_by')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampsTz();
            $table->index(['account_type', 'target_id', 'status']);
        });

        Schema::connection('tenant')->create('staff_user_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_profile_id')->unique()->constrained('staff_profiles')->cascadeOnDelete();
            $table->unsignedBigInteger('platform_user_id')->unique();
            $table->string('status', 24)->default('active');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('staff_user_accounts');
        Schema::connection('tenant')->dropIfExists('portal_invitations');
        Schema::connection('tenant')->table('admission_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('student_id');
            $table->dropColumn('review_note');
        });
        Schema::connection('tenant')->table('admission_periods', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropConstrainedForeignId('study_program_id');
            $table->dropColumn('selection_method');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('learning_assignments', function (Blueprint $table): void {
            $table->id(); $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->string('title', 180); $table->text('description')->nullable();
            $table->string('assignment_type', 40); $table->timestampTz('available_from')->nullable();
            $table->timestampTz('due_at')->nullable(); $table->decimal('maximum_score', 7, 2)->default(100);
            $table->string('status', 24)->default('draft'); $table->unsignedBigInteger('created_by');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('assignment_submissions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('assignment_id')->constrained('learning_assignments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->text('submission_text')->nullable(); $table->timestampTz('submitted_at')->nullable();
            $table->string('status', 24)->default('submitted'); $table->decimal('score', 7, 2)->nullable();
            $table->text('feedback')->nullable(); $table->unsignedBigInteger('graded_by')->nullable();
            $table->timestampTz('graded_at')->nullable(); $table->timestampsTz();
            $table->unique(['assignment_id', 'student_id']);
        });

        Schema::connection('tenant')->create('question_banks', function (Blueprint $table): void {
            $table->id(); $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('title', 180); $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('questions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('question_bank_id')->constrained('question_banks')->cascadeOnDelete();
            $table->string('question_type', 24); $table->text('prompt'); $table->text('explanation')->nullable();
            $table->decimal('default_points', 7, 2)->default(1); $table->jsonb('metadata')->default('{}');
            $table->string('status', 20)->default('active'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('question_options', function (Blueprint $table): void {
            $table->id(); $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->string('option_key', 12); $table->text('option_text'); $table->boolean('is_correct')->default(false);
            $table->timestampsTz(); $table->unique(['question_id', 'option_key']);
        });

        Schema::connection('tenant')->create('exam_sessions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('academic_class_id')->constrained('academic_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->string('title', 180); $table->timestampTz('starts_at'); $table->timestampTz('ends_at');
            $table->unsignedSmallInteger('duration_minutes'); $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('created_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('exam_session_questions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->unsignedSmallInteger('display_order'); $table->text('snapshot_prompt');
            $table->jsonb('snapshot_options')->default('[]'); $table->string('correct_answer_snapshot', 12)->nullable();
            $table->decimal('points', 7, 2); $table->timestampsTz();
            $table->unique(['exam_session_id', 'display_order']);
        });

        Schema::connection('tenant')->create('exam_attempts', function (Blueprint $table): void {
            $table->id(); $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestampTz('started_at'); $table->timestampTz('expires_at'); $table->timestampTz('submitted_at')->nullable();
            $table->string('status', 24)->default('in_progress'); $table->decimal('total_score', 8, 2)->nullable();
            $table->timestampsTz(); $table->unique(['exam_session_id', 'student_id']);
        });

        Schema::connection('tenant')->create('exam_answers', function (Blueprint $table): void {
            $table->id(); $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('exam_session_question_id')->constrained('exam_session_questions')->cascadeOnDelete();
            $table->string('selected_option', 12)->nullable(); $table->text('answer_text')->nullable();
            $table->boolean('is_correct')->nullable(); $table->decimal('score', 7, 2)->nullable();
            $table->timestampsTz(); $table->unique(['exam_attempt_id', 'exam_session_question_id']);
        });

        Schema::connection('tenant')->create('student_remedial_records', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->string('reason', 180); $table->text('intervention_plan');
            $table->string('status', 24)->default('planned'); $table->date('scheduled_on')->nullable();
            $table->date('completed_on')->nullable(); $table->decimal('result_score', 7, 2)->nullable();
            $table->unsignedBigInteger('created_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('student_enrichment_records', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('activity', 180); $table->text('description')->nullable();
            $table->string('status', 24)->default('planned'); $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable(); $table->unsignedBigInteger('created_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('pkl_placements', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('company_name', 180); $table->string('company_address', 255)->nullable();
            $table->string('industry', 120)->nullable(); $table->date('starts_on'); $table->date('ends_on');
            $table->string('supervisor_name', 180)->nullable(); $table->string('supervisor_phone', 40)->nullable();
            $table->string('status', 24)->default('planned'); $table->unsignedBigInteger('created_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('pkl_evaluations', function (Blueprint $table): void {
            $table->id(); $table->foreignId('pkl_placement_id')->constrained('pkl_placements')->cascadeOnDelete();
            $table->string('evaluator_type', 24); $table->string('competency', 160);
            $table->decimal('score', 7, 2); $table->text('feedback')->nullable();
            $table->unsignedBigInteger('evaluated_by'); $table->timestampTz('evaluated_at'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('ukk_assessments', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs')->nullOnDelete();
            $table->string('assessment_name', 180); $table->string('scheme', 80)->nullable();
            $table->date('assessed_on'); $table->decimal('score', 7, 2)->nullable();
            $table->string('result', 24)->default('pending'); $table->text('notes')->nullable();
            $table->unsignedBigInteger('assessed_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('student_portfolio_items', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title', 180); $table->text('description')->nullable();
            $table->string('artifact_key', 500)->nullable(); $table->string('artifact_url', 500)->nullable();
            $table->string('visibility', 20)->default('private'); $table->string('review_status', 24)->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable(); $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('student_certifications', function (Blueprint $table): void {
            $table->id(); $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('certification_name', 180); $table->string('issuing_body', 180)->nullable();
            $table->string('certificate_number', 100)->nullable(); $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable(); $table->string('verification_url', 500)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('student_certifications');
        Schema::connection('tenant')->dropIfExists('student_portfolio_items');
        Schema::connection('tenant')->dropIfExists('ukk_assessments');
        Schema::connection('tenant')->dropIfExists('pkl_evaluations');
        Schema::connection('tenant')->dropIfExists('pkl_placements');
        Schema::connection('tenant')->dropIfExists('student_enrichment_records');
        Schema::connection('tenant')->dropIfExists('student_remedial_records');
        Schema::connection('tenant')->dropIfExists('exam_answers');
        Schema::connection('tenant')->dropIfExists('exam_attempts');
        Schema::connection('tenant')->dropIfExists('exam_session_questions');
        Schema::connection('tenant')->dropIfExists('exam_sessions');
        Schema::connection('tenant')->dropIfExists('question_options');
        Schema::connection('tenant')->dropIfExists('questions');
        Schema::connection('tenant')->dropIfExists('question_banks');
        Schema::connection('tenant')->dropIfExists('assignment_submissions');
        Schema::connection('tenant')->dropIfExists('learning_assignments');
    }
};

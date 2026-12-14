<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->table('exam_session_questions', function (Blueprint $table): void {
            $table->string('question_type', 24)->default('multiple_choice');
        });
        Schema::connection('tenant')->table('exam_answers', function (Blueprint $table): void {
            $table->text('feedback')->nullable();
            $table->unsignedBigInteger('graded_by')->nullable();
            $table->timestampTz('graded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('exam_answers', function (Blueprint $table): void {
            $table->dropColumn(['feedback', 'graded_by', 'graded_at']);
        });
        Schema::connection('tenant')->table('exam_session_questions', function (Blueprint $table): void {
            $table->dropColumn('question_type');
        });
    }
};

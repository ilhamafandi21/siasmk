<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('student_user_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->unsignedBigInteger('platform_user_id')->unique();
            $table->string('status', 24)->default('active');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('guardian_user_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guardian_id')->unique()->constrained('guardians')->cascadeOnDelete();
            $table->unsignedBigInteger('platform_user_id')->unique();
            $table->string('status', 24)->default('pending');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('guardian_user_accounts');
        Schema::connection('tenant')->dropIfExists('student_user_accounts');
    }
};

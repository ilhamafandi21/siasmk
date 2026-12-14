<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('pgsql')->create('platform_user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_key', 80);
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['user_id', 'role_key']);
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql')->dropIfExists('platform_user_roles');
    }
};

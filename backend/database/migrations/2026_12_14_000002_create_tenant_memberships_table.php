<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('pgsql')->create('tenant_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_key', 80);
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id', 'role_key']);
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql')->dropIfExists('tenant_memberships');
    }
};

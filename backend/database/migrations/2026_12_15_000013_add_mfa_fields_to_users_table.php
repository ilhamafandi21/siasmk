<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('pgsql')->table('users', function (Blueprint $table): void {
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_pending_secret')->nullable();
            $table->timestampTz('mfa_pending_expires_at')->nullable();
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->json('mfa_recovery_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql')->table('users', function (Blueprint $table): void {
            $table->dropColumn(['mfa_secret', 'mfa_pending_secret', 'mfa_pending_expires_at', 'mfa_enabled_at', 'mfa_recovery_codes']);
        });
    }
};

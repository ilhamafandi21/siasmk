<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $columns = [
            'mfa_secret',
            'mfa_pending_secret',
            'mfa_pending_expires_at',
            'mfa_enabled_at',
            'mfa_recovery_codes',
        ];
        $existing = array_values(array_filter(
            $columns,
            fn (string $column): bool => Schema::connection('pgsql')->hasColumn('users', $column)
        ));
        if ($existing === []) {
            return;
        }

        Schema::connection('pgsql')->table(
            'users',
            fn (Blueprint $table) => $table->dropColumn($existing)
        );
    }

    public function down(): void
    {
        if (Schema::connection('pgsql')->hasColumn('users', 'mfa_enabled_at')) {
            return;
        }

        Schema::connection('pgsql')->table('users', function (Blueprint $table): void {
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_pending_secret')->nullable();
            $table->timestampTz('mfa_pending_expires_at')->nullable();
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->json('mfa_recovery_codes')->nullable();
        });
    }
};

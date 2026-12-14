<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('portal_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('account_type', 24);
            $table->unsignedBigInteger('target_id');
            $table->string('token_hash', 64)->unique();
            $table->string('status', 24)->default('pending');
            $table->timestampTz('expires_at');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('claimed_by')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampsTz();
            $table->index(['account_type', 'target_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('portal_invitations');
    }
};

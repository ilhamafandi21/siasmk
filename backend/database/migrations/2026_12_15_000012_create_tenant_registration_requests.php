<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('pgsql')->create('tenant_registration_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('school_name', 180);
            $table->string('slug', 80)->index();
            $table->string('contact_name', 180);
            $table->string('contact_email', 255)->index();
            $table->string('contact_phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('provisioned_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql')->dropIfExists('tenant_registration_requests');
    }
};

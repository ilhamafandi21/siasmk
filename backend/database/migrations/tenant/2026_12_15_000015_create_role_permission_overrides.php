<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('role_permission_overrides', function (Blueprint $table): void {
            $table->id();
            $table->string('role_key', 80);
            $table->string('permission_key', 120);
            $table->boolean('is_granted');
            $table->unsignedBigInteger('updated_by');
            $table->timestampsTz();
            $table->unique(['role_key', 'permission_key']);
            $table->index('permission_key');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('role_permission_overrides');
    }
};

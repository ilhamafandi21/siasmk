<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('pgsql')->create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('slug', 100)->unique();
            $table->string('status', 24)->default('provisioning')->index();
            $table->string('database_host', 255);
            $table->unsignedSmallInteger('database_port')->default(5432);
            $table->string('database_name', 63)->unique();
            $table->string('database_username', 63);
            $table->text('database_password_encrypted');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql')->dropIfExists('tenants');
    }
};

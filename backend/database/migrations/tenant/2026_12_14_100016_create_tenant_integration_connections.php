<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('integration_connections', function (Blueprint $table): void {
            $table->id(); $table->string('provider', 60)->unique();
            $table->text('credentials_encrypted'); $table->jsonb('settings')->default('{}');
            $table->string('status', 24)->default('configured'); $table->timestampTz('verified_at')->nullable();
            $table->unsignedBigInteger('configured_by'); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('whatsapp_delivery_events', function (Blueprint $table): void {
            $table->id(); $table->string('provider_message_id', 180); $table->string('delivery_status', 24);
            $table->timestampTz('occurred_at'); $table->jsonb('provider_payload')->default('{}');
            $table->timestampsTz(); $table->unique(['provider_message_id', 'delivery_status', 'occurred_at'], 'whatsapp_delivery_event_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('whatsapp_delivery_events');
        Schema::connection('tenant')->dropIfExists('integration_connections');
    }
};

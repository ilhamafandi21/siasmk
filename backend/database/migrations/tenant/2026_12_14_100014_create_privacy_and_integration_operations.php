<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('consent_records', function (Blueprint $table): void {
            $table->id(); $table->string('subject_type', 24); $table->unsignedBigInteger('subject_id');
            $table->string('consent_type', 60); $table->string('purpose', 180);
            $table->string('status', 20)->default('granted'); $table->string('evidence_reference', 255)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable(); $table->timestampTz('granted_at');
            $table->unsignedBigInteger('withdrawn_by')->nullable(); $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz(); $table->index(['subject_type', 'subject_id', 'consent_type']);
        });

        Schema::connection('tenant')->create('data_subject_requests', function (Blueprint $table): void {
            $table->id(); $table->string('request_number', 60)->unique();
            $table->string('subject_type', 24); $table->unsignedBigInteger('subject_id');
            $table->string('request_type', 24); $table->text('description');
            $table->string('status', 24)->default('submitted'); $table->timestampTz('received_at');
            $table->timestampTz('due_at')->nullable(); $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestampTz('completed_at')->nullable(); $table->text('response_note')->nullable();
            $table->timestampsTz(); $table->index(['status', 'due_at']);
        });

        Schema::connection('tenant')->create('security_incidents', function (Blueprint $table): void {
            $table->id(); $table->string('incident_number', 60)->unique();
            $table->string('severity', 20); $table->string('status', 24)->default('open');
            $table->string('incident_type', 60); $table->text('summary');
            $table->timestampTz('detected_at'); $table->timestampTz('contained_at')->nullable();
            $table->timestampTz('notified_at')->nullable(); $table->timestampTz('legal_notification_due_at')->nullable();
            $table->text('resolution')->nullable(); $table->unsignedBigInteger('created_by');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('notification_templates', function (Blueprint $table): void {
            $table->id(); $table->string('channel', 20); $table->string('template_key', 100);
            $table->string('locale', 12)->default('id'); $table->text('content');
            $table->string('provider_template_name', 120)->nullable(); $table->string('status', 20)->default('draft');
            $table->timestampsTz(); $table->unique(['channel', 'template_key', 'locale']);
        });

        Schema::connection('tenant')->create('notification_outbox', function (Blueprint $table): void {
            $table->id(); $table->string('channel', 20); $table->string('recipient', 190);
            $table->string('template_key', 100); $table->jsonb('payload')->default('{}');
            $table->string('status', 20)->default('pending'); $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('scheduled_at')->nullable(); $table->timestampTz('sent_at')->nullable();
            $table->string('provider_message_id', 150)->nullable(); $table->text('last_error')->nullable();
            $table->timestampsTz(); $table->index(['status', 'scheduled_at']);
        });

        Schema::connection('tenant')->create('whatsapp_consents', function (Blueprint $table): void {
            $table->id(); $table->string('recipient', 40); $table->string('purpose', 120);
            $table->string('status', 20)->default('granted'); $table->string('consent_source', 60);
            $table->timestampTz('granted_at'); $table->timestampTz('withdrawn_at')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable(); $table->timestampsTz();
            $table->index(['recipient', 'status']);
        });

        Schema::connection('tenant')->create('dapodik_sync_jobs', function (Blueprint $table): void {
            $table->id(); $table->string('job_number', 60)->unique(); $table->string('direction', 12);
            $table->string('status', 24)->default('created'); $table->string('source_file_key', 500)->nullable();
            $table->string('report_file_key', 500)->nullable(); $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_success')->default(0); $table->unsignedInteger('rows_failed')->default(0);
            $table->unsignedInteger('conflict_count')->default(0); $table->jsonb('options')->default('{}');
            $table->text('error_summary')->nullable(); $table->unsignedBigInteger('created_by');
            $table->timestampTz('started_at')->nullable(); $table->timestampTz('completed_at')->nullable(); $table->timestampsTz();
        });

        Schema::connection('tenant')->create('dapodik_field_mappings', function (Blueprint $table): void {
            $table->id(); $table->string('local_entity', 80); $table->string('local_field', 100);
            $table->string('dapodik_field', 120); $table->string('owner_system', 20);
            $table->jsonb('transform_configuration')->default('{}'); $table->boolean('is_active')->default(true);
            $table->timestampsTz(); $table->unique(['local_entity', 'local_field', 'dapodik_field']);
        });

        Schema::connection('tenant')->create('external_record_links', function (Blueprint $table): void {
            $table->id(); $table->string('local_entity_type', 80); $table->string('local_entity_id', 80);
            $table->string('external_system', 40); $table->string('external_id', 120);
            $table->string('owner_system', 20); $table->string('sync_version', 80)->nullable();
            $table->timestampTz('last_synced_at')->nullable(); $table->timestampsTz();
            $table->unique(['local_entity_type', 'local_entity_id', 'external_system']);
            $table->unique(['external_system', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('external_record_links');
        Schema::connection('tenant')->dropIfExists('dapodik_field_mappings');
        Schema::connection('tenant')->dropIfExists('dapodik_sync_jobs');
        Schema::connection('tenant')->dropIfExists('whatsapp_consents');
        Schema::connection('tenant')->dropIfExists('notification_outbox');
        Schema::connection('tenant')->dropIfExists('notification_templates');
        Schema::connection('tenant')->dropIfExists('security_incidents');
        Schema::connection('tenant')->dropIfExists('data_subject_requests');
        Schema::connection('tenant')->dropIfExists('consent_records');
    }
};

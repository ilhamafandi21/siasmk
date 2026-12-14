<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('tenant')->create('correspondence_records', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 12);
            $table->string('document_number', 80)->unique();
            $table->date('document_date');
            $table->string('subject', 255);
            $table->string('sender', 180)->nullable();
            $table->string('recipient', 180)->nullable();
            $table->string('classification', 24)->default('internal');
            $table->string('status', 24)->default('registered');
            $table->text('summary')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestampsTz();
            $table->index(['direction', 'document_date']);
        });

        Schema::connection('tenant')->create('retention_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('document_type', 60);
            $table->unsignedSmallInteger('retention_months');
            $table->string('disposition_action', 24)->default('review');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('archive_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 60);
            $table->string('title', 180);
            $table->string('storage_driver', 24)->default('local');
            $table->string('object_key', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size');
            $table->string('sha256_checksum', 64);
            $table->string('classification', 24)->default('internal');
            $table->foreignId('retention_policy_id')->nullable()->constrained('retention_policies')->nullOnDelete();
            $table->date('retention_until')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->unsignedBigInteger('uploaded_by');
            $table->timestampsTz();
            $table->index(['document_type', 'classification']);
        });

        Schema::connection('tenant')->create('legal_holds', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 80);
            $table->string('subject_id', 80);
            $table->text('reason');
            $table->unsignedBigInteger('placed_by');
            $table->timestampTz('placed_at');
            $table->unsignedBigInteger('released_by')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->text('release_note')->nullable();
            $table->timestampsTz();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::connection('tenant')->create('library_books', function (Blueprint $table): void {
            $table->id();
            $table->string('isbn', 20)->nullable()->unique();
            $table->string('title', 255);
            $table->string('authors', 255)->nullable();
            $table->string('publisher', 180)->nullable();
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('library_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->string('barcode', 80)->unique();
            $table->string('condition_status', 24)->default('good');
            $table->string('status', 24)->default('available');
            $table->timestampsTz();
        });

        Schema::connection('tenant')->create('library_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('copy_id')->constrained('library_copies')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->date('checked_out_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            $table->decimal('fine_amount', 12, 2)->default(0);
            $table->string('status', 24)->default('borrowed');
            $table->unsignedBigInteger('loaned_by');
            $table->unsignedBigInteger('returned_by')->nullable();
            $table->timestampsTz();
            $table->index(['student_id', 'status']);
        });

        Schema::connection('tenant')->create('library_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->timestampTz('reserved_at');
            $table->timestampTz('fulfilled_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('library_reservations');
        Schema::connection('tenant')->dropIfExists('library_loans');
        Schema::connection('tenant')->dropIfExists('library_copies');
        Schema::connection('tenant')->dropIfExists('library_books');
        Schema::connection('tenant')->dropIfExists('legal_holds');
        Schema::connection('tenant')->dropIfExists('archive_documents');
        Schema::connection('tenant')->dropIfExists('retention_policies');
        Schema::connection('tenant')->dropIfExists('correspondence_records');
    }
};

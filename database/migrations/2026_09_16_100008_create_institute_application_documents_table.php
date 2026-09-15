<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supporting documents of an institute application.
 *
 * Files live on the private institute_documents disk at a path built only
 * from server-generated ULIDs. A row is reserved with status "uploading"
 * before the file is written and becomes "stored" once the write succeeds;
 * stale reservations and unreferenced files are removed by a scheduled
 * cleanup. Submitted documents are removed softly (removed_at) so reviewers
 * keep the record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_application_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('application_id')->constrained('institute_applications')->restrictOnDelete();
            $table->foreignUlid('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('disk', 32);
            $table->string('storage_path', 191)->collation('utf8mb4_bin')->unique();
            $table->string('original_name', 150);
            $table->string('extension', 8);
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('scan_status', 16)->default('not_scanned');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUlid('removed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['application_id', 'status', 'removed_at'], 'application_documents_application_index');
            $table->index(['status', 'created_at'], 'application_documents_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_application_documents');
    }
};

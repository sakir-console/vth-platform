<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail (Phase 1D-A).
 *
 * Deliberately without foreign keys: audit rows must outlive the records they
 * describe. Properties hold identifiers and statuses only — never passwords,
 * credentials, document contents, reasons or contact details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->timestamp('occurred_at', 6)->useCurrent();
            $table->string('actor_type', 16);
            $table->char('actor_user_id', 26)->nullable();
            $table->string('event', 96);
            $table->string('subject_type', 64)->nullable();
            $table->char('subject_id', 26)->nullable();
            $table->char('institute_id', 26)->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->index(['subject_type', 'subject_id', 'occurred_at'], 'audit_logs_subject_index');
            $table->index(['actor_user_id', 'occurred_at'], 'audit_logs_actor_index');
            $table->index(['institute_id', 'occurred_at'], 'audit_logs_institute_index');
            $table->index(['event', 'occurred_at'], 'audit_logs_event_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};

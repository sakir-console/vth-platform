<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-C: one row per student application status change. Notes shown to
 * the guardian and internal reviewer notes are separate columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_application_status_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('application_id')->constrained('student_applications')->restrictOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignUlid('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 32);
            $table->text('applicant_visible_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['application_id', 'id'], 'student_histories_application_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_application_status_histories');
    }
};

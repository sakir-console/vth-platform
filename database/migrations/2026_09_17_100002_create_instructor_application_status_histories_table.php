<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-B: one row per instructor application status change. Notes shown
 * to the applicant and internal reviewer notes are separate columns; audit
 * records keep only statuses and identifiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instructor_application_status_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('application_id')->constrained('instructor_applications')->restrictOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignUlid('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 32);
            $table->text('applicant_visible_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['application_id', 'id'], 'instructor_histories_application_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_application_status_histories');
    }
};

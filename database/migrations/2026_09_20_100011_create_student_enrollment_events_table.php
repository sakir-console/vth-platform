<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: the history of one enrollment — creation, roll changes, activation,
 * moves and endings, with the previous and new status and roll number.
 * Append-only: rows are never updated or deleted. Reasons stay on the
 * enrollment; audit_logs keep identifiers only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollment_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->string('event', 24);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->string('from_roll_number', 16)->collation('utf8mb4_bin')->nullable();
            $table->string('to_roll_number', 16)->collation('utf8mb4_bin')->nullable();
            $table->foreignUlid('related_enrollment_id')->nullable()->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignUlid('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');

            $table->index(['student_enrollment_id', 'occurred_at', 'id'], 'student_enrollment_events_enrollment_index');
        });

        DB::statement("alter table `student_enrollment_events` add constraint `student_enrollment_events_event_check` check (`event` in ('created', 'roll_changed', 'activated', 'moved', 'ended', 'cancelled', 'completed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollment_events');
    }
};

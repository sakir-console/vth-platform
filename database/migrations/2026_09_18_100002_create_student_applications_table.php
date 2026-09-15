<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-C: a guardian applies to enrol a child at an institute. Only the
 * child's display name and the guardian's relationship are collected (class,
 * roll and assignments are Phase 2).
 *
 * Children may share a name, so names are never unique: student_name_key is a
 * normalised copy used only for reviewer duplicate warnings.
 * (applicant_user_id, submission_key) makes an accidental repeat submission
 * return the existing application. student_user_id and membership_id are set
 * on approval; the guardian link references the application, never the
 * other way round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_applications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('applicant_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->string('status', 32);
            $table->string('student_display_name', 120);
            $table->string('student_name_key', 120);
            $table->string('relationship', 24);
            $table->text('applicant_message')->nullable();
            $table->uuid('submission_key');
            $table->timestamp('declaration_accepted_at')->nullable();
            $table->unsignedSmallInteger('submission_count')->default(0);
            $table->timestamp('first_submitted_at')->nullable();
            $table->timestamp('last_submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUlid('student_user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained('institute_memberships')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['applicant_user_id', 'submission_key'], 'student_applications_submission_unique');
            $table->index(['institute_id', 'status', 'last_submitted_at'], 'student_applications_queue_index');
            $table->index(['applicant_user_id', 'status'], 'student_applications_applicant_index');
            $table->index(['institute_id', 'student_name_key'], 'student_applications_name_index');
        });

        DB::statement("alter table `student_applications` add constraint `student_applications_status_check` check (`status` in ('pending_institute_approval', 'more_information_required', 'approved', 'rejected', 'withdrawn'))");
        DB::statement("alter table `student_applications` add constraint `student_applications_relationship_check` check (`relationship` in ('mother', 'father', 'other_guardian'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('student_applications');
    }
};

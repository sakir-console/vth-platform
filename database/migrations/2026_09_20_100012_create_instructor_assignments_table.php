<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: an instructor teaching one class subject in one section. planned
 * (draft session) and active are live; ended and cancelled are immutable.
 * Only an active assignment in an active session grants roster access.
 *
 * The section and class-subject keys share session_class_id,
 * academic_session_id and institute_id, so both must belong to the same
 * session class; the membership key ties the membership to this institute
 * and instructor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instructor_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->ulid('class_section_id');
            $table->ulid('class_subject_id');
            $table->ulid('membership_id');
            $table->ulid('instructor_user_id');
            $table->string('status', 16);
            $table->foreignUlid('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignUlid('ended_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('end_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('live_membership_id', 26)->nullable()->storedAs("(case when `status` in ('planned', 'active') then `membership_id` end)");
            $table->timestamps();

            $table->foreign(['class_section_id', 'session_class_id', 'academic_session_id', 'institute_id'], 'instructor_assignments_section_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id'])->on('class_sections')->restrictOnDelete();
            $table->foreign(['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id'], 'instructor_assignments_subject_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id'])->on('class_subjects')->restrictOnDelete();
            $table->foreign(['membership_id', 'institute_id', 'instructor_user_id'], 'instructor_assignments_membership_fk')
                ->references(['id', 'institute_id', 'user_id'])->on('institute_memberships')->restrictOnDelete();
            $table->unique(['class_section_id', 'class_subject_id', 'live_membership_id'], 'instructor_assignments_live_unique');
            $table->index(['membership_id', 'status'], 'instructor_assignments_membership_status_index');
            $table->index(['academic_session_id', 'status'], 'instructor_assignments_session_status_index');
        });

        DB::statement("alter table `instructor_assignments` add constraint `instructor_assignments_status_check` check (`status` in ('planned', 'active', 'ended', 'cancelled'))");
        DB::statement("alter table `instructor_assignments` add constraint `instructor_assignments_ended_check` check ((`status` in ('ended', 'cancelled')) = (`ended_at` is not null))");
        DB::statement("alter table `instructor_assignments` add constraint `instructor_assignments_activated_check` check (`status` <> 'active' or `activated_at` is not null)");
        DB::statement('alter table `instructor_assignments` add constraint `instructor_assignments_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_assignments');
    }
};

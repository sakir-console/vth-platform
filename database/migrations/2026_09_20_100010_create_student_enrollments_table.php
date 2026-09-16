<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: a student's enrollment in a section. Records are never deleted.
 *
 * - planned (draft session) and active are live; moved, withdrawn,
 *   transferred_out, completed and cancelled are ended and immutable.
 * - One current (active) enrollment per student across VTH.
 * - One live enrollment per student per session, so a planned enrollment for
 *   a future session never takes the current slot.
 * - A supplied roll number is unique among live enrollments of the section,
 *   so planned enrollments reserve their roll.
 *
 * The section key ties the row to its class, session and institute; the
 * membership key ties the membership to this institute and student.
 */
return new class extends Migration
{
    private const LIVE = "'planned', 'active'";

    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->ulid('class_section_id');
            $table->ulid('membership_id');
            $table->ulid('student_user_id');
            $table->string('roll_number', 16)->collation('utf8mb4_bin')->nullable();
            $table->string('status', 24);
            $table->date('enrolled_on');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->foreignUlid('previous_enrollment_id')->nullable()->unique('student_enrollments_previous_unique')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('ended_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('current_student_user_id', 26)->nullable()->storedAs("(case when `status` = 'active' then `student_user_id` end)");
            $table->char('live_student_user_id', 26)->nullable()->storedAs('(case when `status` in ('.self::LIVE.') then `student_user_id` end)');
            $table->string('live_roll_number', 16)->collation('utf8mb4_bin')->nullable()->storedAs('(case when `status` in ('.self::LIVE.') then `roll_number` end)');
            $table->timestamps();

            $table->foreign(['class_section_id', 'session_class_id', 'academic_session_id', 'institute_id'], 'student_enrollments_section_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id'])->on('class_sections')->restrictOnDelete();
            $table->foreign(['membership_id', 'institute_id', 'student_user_id'], 'student_enrollments_membership_fk')
                ->references(['id', 'institute_id', 'user_id'])->on('institute_memberships')->restrictOnDelete();
            $table->unique('current_student_user_id', 'student_enrollments_current_unique');
            $table->unique(['academic_session_id', 'live_student_user_id'], 'student_enrollments_session_student_unique');
            $table->unique(['class_section_id', 'live_roll_number'], 'student_enrollments_roll_unique');
            $table->index(['class_section_id', 'status'], 'student_enrollments_section_status_index');
            $table->index(['student_user_id', 'status'], 'student_enrollments_student_status_index');
            $table->index(['academic_session_id', 'status'], 'student_enrollments_session_status_index');
        });

        DB::statement("alter table `student_enrollments` add constraint `student_enrollments_status_check` check (`status` in ('planned', 'active', 'moved', 'withdrawn', 'transferred_out', 'completed', 'cancelled'))");
        DB::statement('alter table `student_enrollments` add constraint `student_enrollments_ended_check` check ((`status` in ('.self::LIVE.')) = (`ended_at` is null))');
        DB::statement("alter table `student_enrollments` add constraint `student_enrollments_activated_check` check (`status` <> 'active' or `activated_at` is not null)");
        DB::statement("alter table `student_enrollments` add constraint `student_enrollments_roll_check` check (`roll_number` is null or regexp_like(`roll_number`, '^[0-9A-Z][0-9A-Z-]{0,15}$', 'c'))");
        DB::statement('alter table `student_enrollments` add constraint `student_enrollments_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};

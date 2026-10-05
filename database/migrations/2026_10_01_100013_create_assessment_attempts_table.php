<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A3, D-208): one child's in-app attempt at an assessment, a
 * learner table (D-170: microsecond instants from the transaction's single
 * `$now`, written under the profile lock). The keys prove that the attempt
 * is for an in-app assessment of that institute, section, class subject
 * and subject, and that the child's enrolment was in that section. One
 * attempt per child and assessment; only status, last_activity_at,
 * submitted_at and updated_at ever change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('assessment_id');
            $table->string('delivery', 8)->default('in_app');
            $table->ulid('institute_id');
            $table->ulid('class_section_id');
            $table->ulid('class_subject_id');
            $table->ulid('subject_id');
            $table->ulid('student_user_id');
            $table->ulid('student_enrollment_id');
            $table->string('status', 12);
            $table->char('start_key', 36);
            $table->date('started_on');
            $table->timestamp('started_at', 6);
            $table->timestamp('last_activity_at', 6);
            $table->timestamp('submitted_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['assessment_id', 'student_user_id'], 'assessment_attempts_student_unique');
            $table->unique(['student_user_id', 'start_key'], 'assessment_attempts_start_key_unique');
            $table->unique(['id', 'assessment_id', 'student_user_id'], 'assessment_attempts_answer_scope_unique');
            $table->index(['student_user_id', 'status', 'submitted_at'], 'assessment_attempts_student_index');

            $table->foreign('student_user_id', 'assessment_attempts_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $assessment = ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'];
            $table->index($assessment, 'assessment_attempts_assessment_fk_index');
            $table->foreign($assessment, 'assessment_attempts_assessment_fk')
                ->references(['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'])->on('assessments')->restrictOnDelete();

            $enrollment = ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'];
            $table->index($enrollment, 'assessment_attempts_enrollment_fk_index');
            $table->foreign($enrollment, 'assessment_attempts_enrollment_fk')
                ->references(['id', 'student_user_id', 'institute_id', 'class_section_id'])->on('student_enrollments')->restrictOnDelete();
        });

        $checks = [
            'delivery' => "`delivery` = 'in_app'",
            'status' => "`status` in ('open', 'submitted')",
            'submitted' => "(`status` = 'submitted') = (`submitted_at` is not null)",
            'uuid' => "regexp_like(`start_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessment_attempts` add constraint `assessment_attempts_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_attempts');
    }
};

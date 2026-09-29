<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L2): a foundation walk (remediation) of one student, started by
 * the child for a struggling root concept. The scope keys prove the
 * student's own enrollment, a class subject of that class, the curriculum
 * of that offering and a version of it (the pinned V); the root and the
 * pointer are concepts of V. The generated column allows one active walk
 * per student and subject. The current row is mutable; its history is the
 * append-only learning_remediation_steps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_remediations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('student_user_id');
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->ulid('student_enrollment_id');
            $table->ulid('class_subject_id');
            $table->ulid('academic_level_id');
            $table->ulid('subject_id');
            $table->ulid('curriculum_id');
            $table->ulid('curriculum_version_id');
            $table->ulid('root_learning_concept_id');
            $table->ulid('origin_content_id')->nullable();
            $table->string('origin_content_anchor', 8)->nullable();
            $table->string('status', 12);
            $table->string('resolution', 24)->nullable();
            $table->ulid('current_learning_concept_id')->nullable();
            $table->string('current_action', 16)->nullable();
            $table->unsignedTinyInteger('current_depth')->nullable();
            $table->unsignedTinyInteger('current_attempt')->nullable();
            $table->unsignedTinyInteger('probes_used')->default(0);
            $table->char('start_key', 36);
            $table->char('active_subject_id', 26)->nullable()->storedAs("(case when `status` = 'active' then `subject_id` end)");
            $table->timestamp('started_at', 6);
            $table->timestamp('ended_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['student_user_id', 'start_key'], 'learning_remediations_start_key_unique');
            $table->unique(['student_user_id', 'active_subject_id'], 'learning_remediations_active_unique');
            $table->unique(['id', 'student_user_id', 'subject_id'], 'learning_remediations_run_scope_unique');
            $table->unique(['id', 'student_user_id', 'subject_id', 'curriculum_version_id'], 'learning_remediations_step_scope_unique');
            $table->unique(['id', 'student_user_id', 'subject_id', 'root_learning_concept_id'], 'learning_remediations_reward_scope_unique');
            $table->index(['student_user_id', 'root_learning_concept_id', 'status', 'ended_at'], 'learning_remediations_cooldown_index');

            $table->foreign('student_user_id', 'learning_remediations_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $enrollment = ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'];
            $table->index($enrollment, 'learning_remediations_enrollment_fk_index');
            $table->foreign($enrollment, 'learning_remediations_enrollment_fk')
                ->references(['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'])->on('student_enrollments')->restrictOnDelete();

            $classSubject = ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'];
            $table->index($classSubject, 'learning_remediations_class_subject_fk_index');
            $table->foreign($classSubject, 'learning_remediations_class_subject_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'])->on('class_subjects')->restrictOnDelete();

            $table->index(['curriculum_id', 'academic_level_id', 'subject_id'], 'learning_remediations_curriculum_fk_index');
            $table->foreign(['curriculum_id', 'academic_level_id', 'subject_id'], 'learning_remediations_curriculum_fk')
                ->references(['id', 'academic_level_id', 'subject_id'])->on('curricula')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'curriculum_id'], 'learning_remediations_curriculum_version_fk_index');
            $table->foreign(['curriculum_version_id', 'curriculum_id'], 'learning_remediations_curriculum_version_fk')
                ->references(['id', 'curriculum_id'])->on('curriculum_versions')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'root_learning_concept_id'], 'learning_remediations_root_fk_index');
            $table->foreign(['curriculum_version_id', 'root_learning_concept_id'], 'learning_remediations_root_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'current_learning_concept_id'], 'learning_remediations_current_fk_index');
            $table->foreign(['curriculum_version_id', 'current_learning_concept_id'], 'learning_remediations_current_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();

            $table->index(['origin_content_id', 'curriculum_id', 'origin_content_anchor'], 'learning_remediations_origin_fk_index');
            $table->foreign(['origin_content_id', 'curriculum_id', 'origin_content_anchor'], 'learning_remediations_origin_fk')
                ->references(['id', 'curriculum_id', 'anchor'])->on('contents')->restrictOnDelete();
        });

        $checks = [
            'status' => "`status` in ('active', 'resolved', 'abandoned', 'superseded')",
            'resolution' => "`resolution` is null or `resolution` in ('foundation_fixed', 'no_gap_found', 'root_still_hard', 'left', 'curriculum_changed', 'enrollment_changed')",
            'ended' => "(`status` = 'active') = (`ended_at` is null)",
            'resolution_status' => "((`status` = 'active') = (`resolution` is null))"
                ." and (`status` <> 'resolved' or `resolution` in ('foundation_fixed', 'no_gap_found', 'root_still_hard'))"
                ." and (`status` <> 'abandoned' or `resolution` in ('left', 'enrollment_changed'))"
                ." and (`status` <> 'superseded' or `resolution` = 'curriculum_changed')",
            'pointer' => "(`status` = 'active') = (`current_learning_concept_id` is not null and `current_action` is not null and `current_depth` is not null and `current_attempt` is not null)",
            'action' => "`current_action` is null or `current_action` in ('probe', 'learn', 'relearn_root')",
            'depth' => '`current_depth` is null or `current_depth` <= 10',
            'attempt' => '`current_attempt` is null or `current_attempt` between 1 and 5',
            'probes' => '`probes_used` <= 50',
            'origin' => '(`origin_content_id` is null) = (`origin_content_anchor` is null)',
            'anchor' => "`origin_content_anchor` is null or `origin_content_anchor` in ('topic', 'concept')",
            'uuid' => "regexp_like(`start_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_remediations` add constraint `learning_remediations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_remediations');
    }
};

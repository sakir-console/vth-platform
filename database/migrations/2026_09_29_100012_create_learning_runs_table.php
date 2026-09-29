<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L3): one pass of a student through a lesson, a next-day
 * refresher or a foundation probe. The scope keys prove the student's own
 * enrollment, a class subject of that class, the curriculum of that
 * offering, a version of it, a content of that curriculum and a content
 * version of that content (pinned at start, D-159); a focus concept is one
 * the pinned version declares, and a walk run belongs to a walk of the same
 * student and subject. The generated open_target allows one open run per
 * student and target. Learner times are written from one instant per
 * transaction with microseconds (D-170).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_runs', function (Blueprint $table) {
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
            $table->ulid('content_id');
            $table->string('content_anchor', 8);
            $table->ulid('content_version_id');
            $table->string('kind', 8);
            $table->string('mode', 12);
            $table->ulid('focus_learning_concept_id')->nullable();
            $table->ulid('learning_remediation_id')->nullable();
            $table->string('status', 12);
            $table->string('outcome', 8)->nullable();
            $table->string('closed_reason', 24)->nullable();
            $table->string('current_variant', 16)->nullable();
            $table->unsignedTinyInteger('variants_seen_mask')->default(0);
            $table->unsignedSmallInteger('explain_again_count')->default(0);
            $table->unsignedTinyInteger('round_number')->default(0);
            $table->unsignedTinyInteger('max_rounds');
            $table->char('start_key', 36);
            $table->string('open_target', 40)->nullable()->storedAs(
                "(case when `status` in ('explaining', 'checking') then (case"
                ." when `learning_remediation_id` is not null then concat('walk:', `learning_remediation_id`)"
                ." when `kind` = 'review' then concat('review:', `focus_learning_concept_id`)"
                ." else concat('lesson:', `content_id`) end) end)",
            );
            $table->date('started_on');
            $table->timestamp('started_at', 6);
            $table->timestamp('last_activity_at', 6);
            $table->timestamp('ended_at', 6)->nullable();
            $table->date('ended_on')->nullable();
            $table->timestamps(6);

            $table->unique(['student_user_id', 'start_key'], 'learning_runs_start_key_unique');
            $table->unique(['student_user_id', 'open_target'], 'learning_runs_open_unique');
            $table->unique(['id', 'student_user_id', 'content_version_id'], 'learning_runs_version_scope_unique');
            $table->unique(['id', 'student_user_id', 'subject_id'], 'learning_runs_subject_scope_unique');
            $table->index(['student_user_id', 'status', 'last_activity_at'], 'learning_runs_activity_index');
            $table->index(['student_user_id', 'session_class_id', 'content_id', 'status'], 'learning_runs_content_index');
            $table->index(['student_user_id', 'institute_id', 'started_on'], 'learning_runs_day_index');
            $table->index(['institute_id', 'class_subject_id', 'started_at'], 'learning_runs_class_subject_index');
            $table->index(['student_user_id', 'status', 'ended_on'], 'learning_runs_study_day_index');

            $table->foreign('student_user_id', 'learning_runs_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $enrollment = ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'];
            $table->index($enrollment, 'learning_runs_enrollment_fk_index');
            $table->foreign($enrollment, 'learning_runs_enrollment_fk')
                ->references(['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'])->on('student_enrollments')->restrictOnDelete();

            $classSubject = ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'];
            $table->index($classSubject, 'learning_runs_class_subject_fk_index');
            $table->foreign($classSubject, 'learning_runs_class_subject_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'])->on('class_subjects')->restrictOnDelete();

            $table->index(['curriculum_id', 'academic_level_id', 'subject_id'], 'learning_runs_curriculum_fk_index');
            $table->foreign(['curriculum_id', 'academic_level_id', 'subject_id'], 'learning_runs_curriculum_fk')
                ->references(['id', 'academic_level_id', 'subject_id'])->on('curricula')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'curriculum_id'], 'learning_runs_curriculum_version_fk_index');
            $table->foreign(['curriculum_version_id', 'curriculum_id'], 'learning_runs_curriculum_version_fk')
                ->references(['id', 'curriculum_id'])->on('curriculum_versions')->restrictOnDelete();

            $table->index(['content_id', 'curriculum_id', 'content_anchor'], 'learning_runs_content_fk_index');
            $table->foreign(['content_id', 'curriculum_id', 'content_anchor'], 'learning_runs_content_fk')
                ->references(['id', 'curriculum_id', 'anchor'])->on('contents')->restrictOnDelete();

            $table->index(['content_version_id', 'content_id'], 'learning_runs_content_version_fk_index');
            $table->foreign(['content_version_id', 'content_id'], 'learning_runs_content_version_fk')
                ->references(['id', 'content_id'])->on('content_versions')->restrictOnDelete();

            $table->index(['content_version_id', 'focus_learning_concept_id'], 'learning_runs_focus_fk_index');
            $table->foreign(['content_version_id', 'focus_learning_concept_id'], 'learning_runs_focus_fk')
                ->references(['content_version_id', 'learning_concept_id'])->on('content_version_concepts')->restrictOnDelete();

            $table->index(['learning_remediation_id', 'student_user_id', 'subject_id'], 'learning_runs_remediation_fk_index');
            $table->foreign(['learning_remediation_id', 'student_user_id', 'subject_id'], 'learning_runs_remediation_fk')
                ->references(['id', 'student_user_id', 'subject_id'])->on('learning_remediations')->restrictOnDelete();
        });

        $variants = "'primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'";
        $checks = [
            'kind' => "`kind` in ('lesson', 'review', 'probe')",
            'mode' => "`mode` in ('full', 'check_only')",
            'status' => "`status` in ('explaining', 'checking', 'completed', 'expired')",
            'outcome' => "`outcome` is null or `outcome` in ('passed', 'not_yet', 'read')",
            'closed_reason' => "`closed_reason` is null or `closed_reason` in ('idle', 'content_withdrawn', 'content_unplaced', 'enrollment_changed', 'class_subject_unavailable', 'remediation_ended')",
            'ended' => "(`status` in ('completed', 'expired')) = (`ended_at` is not null)",
            'ended_on' => '(`ended_at` is null) = (`ended_on` is null)',
            'outcome_status' => "(`status` = 'completed') = (`outcome` is not null)",
            'closed' => "(`status` = 'expired') = (`closed_reason` is not null)",
            'mode_kind' => "(`kind` <> 'probe' or `mode` = 'check_only') and (`kind` <> 'lesson' or `mode` = 'full')",
            'variant' => "((`mode` = 'full') = (`current_variant` is not null)) and (`current_variant` is null or `current_variant` in ({$variants}))",
            'mask' => "`variants_seen_mask` between 0 and 31 and (`mode` = 'full' or `variants_seen_mask` = 0)",
            'explaining' => "`status` <> 'explaining' or `mode` = 'full'",
            'focus' => "(`focus_learning_concept_id` is null) = (`kind` = 'lesson' and `learning_remediation_id` is null)",
            'probe' => "`kind` <> 'probe' or `learning_remediation_id` is not null",
            'review' => "`kind` <> 'review' or `learning_remediation_id` is null",
            'read' => "`outcome` is null or `outcome` <> 'read' or `mode` = 'full'",
            'rounds' => '`max_rounds` between 1 and 2 and `round_number` between 0 and `max_rounds`',
            'anchor' => "`content_anchor` in ('topic', 'concept')",
            'uuid' => "regexp_like(`start_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_runs` add constraint `learning_runs_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_runs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L11, D-194): append-only badges from a fixed catalogue, each
 * awarded once (a topic badge once per topic lineage, which it names in a
 * real topic of its curriculum version). The generated instance_scope makes
 * the award unique over singleton and topic badges alike; it is a guard,
 * never a foreign key target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_badge_awards', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('student_user_id');
            $table->ulid('learning_run_id');
            $table->ulid('subject_id');
            $table->string('badge_key', 24);
            $table->char('instance_key', 26)->nullable();
            $table->string('instance_scope', 26)->storedAs("coalesce(`instance_key`, '')")->nullable(false);
            $table->char('curriculum_version_id', 26)->nullable();
            $table->date('local_date');
            $table->timestamp('occurred_at', 6);

            $table->unique(['student_user_id', 'badge_key', 'instance_scope'], 'learning_badge_awards_award_unique');
            $table->index(['student_user_id', 'occurred_at'], 'learning_badge_awards_student_index');

            $table->index('student_user_id', 'learning_badge_awards_profile_fk_index');
            $table->foreign('student_user_id', 'learning_badge_awards_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $table->index(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_badge_awards_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_badge_awards_run_fk')
                ->references(['id', 'student_user_id', 'subject_id'])->on('learning_runs')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'instance_key'], 'learning_badge_awards_topic_fk_index');
            $table->foreign(['curriculum_version_id', 'instance_key'], 'learning_badge_awards_topic_fk')
                ->references(['curriculum_version_id', 'lineage_id'])->on('curriculum_topics')->restrictOnDelete();
        });

        $checks = [
            'badge_key' => "`badge_key` in ('first_lesson', 'lessons_5', 'lessons_20', 'first_mastered', 'mastered_10', 'topic_mastered', 'foundation_fixed', 'refreshers_5', 'streak_3', 'streak_7', 'streak_30')",
            'topic' => "((`badge_key` = 'topic_mastered') = (`instance_key` is not null)) and ((`instance_key` is null) = (`curriculum_version_id` is null))",
            'instance' => "`instance_key` is null or regexp_like(`instance_key`, '^[0-9a-hjkmnp-tv-z]{26}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_badge_awards` add constraint `learning_badge_awards_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_badge_awards');
    }
};

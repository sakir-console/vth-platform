<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L9): the append-only history of a foundation walk. Every
 * decision of the walker is one step on a concept of the walk's pinned
 * curriculum version; the stored pointer is a pure replay of the steps
 * (C14). A run completes at most one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_remediation_steps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('learning_remediation_id');
            $table->ulid('student_user_id');
            $table->ulid('subject_id');
            $table->ulid('curriculum_version_id');
            $table->unsignedSmallInteger('seq');
            $table->ulid('learning_concept_id');
            $table->unsignedTinyInteger('depth');
            $table->string('outcome', 20);
            $table->ulid('learning_run_id')->nullable();
            $table->timestamp('occurred_at', 6);

            $table->unique(['learning_remediation_id', 'seq'], 'learning_remediation_steps_seq_unique');
            $table->unique('learning_run_id', 'learning_remediation_steps_run_unique');

            $walk = ['learning_remediation_id', 'student_user_id', 'subject_id', 'curriculum_version_id'];
            $table->index($walk, 'learning_remediation_steps_remediation_fk_index');
            $table->foreign($walk, 'learning_remediation_steps_remediation_fk')
                ->references(['id', 'student_user_id', 'subject_id', 'curriculum_version_id'])->on('learning_remediations')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'learning_concept_id'], 'learning_remediation_steps_concept_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_concept_id'], 'learning_remediation_steps_concept_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();

            $table->index(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_remediation_steps_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_remediation_steps_run_fk')
                ->references(['id', 'student_user_id', 'subject_id'])->on('learning_runs')->restrictOnDelete();
        });

        $withRun = "'probe_passed', 'probe_failed', 'learn_passed', 'learn_failed', 'root_passed', 'root_failed'";
        $checks = [
            'outcome' => "`outcome` in ('skipped_mastered', 'skipped_no_material', 'skipped_depth', 'skipped_limit', {$withRun}, 'moved_on', 'root_skipped')",
            'run' => "(`outcome` in ({$withRun})) = (`learning_run_id` is not null)",
            'depth' => '`depth` <= 10',
            'seq' => '`seq` >= 1',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_remediation_steps` add constraint `learning_remediation_steps_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_remediation_steps');
    }
};

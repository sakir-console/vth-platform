<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L7): append-only, source-agnostic mastery evidence and the only
 * input of mastery: one application per (run, round, concept), with the
 * state before and after (C5). Phase 4's only source is check_round; a
 * later source adds its own nullable reference and widens the CHECKs
 * (§3.6). The reward scope key lets a mastery or refresher star name a
 * passed evidence row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_concept_evidence', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('student_user_id');
            $table->ulid('learning_concept_id');
            $table->ulid('subject_id');
            $table->string('source', 16);
            $table->ulid('learning_run_id')->nullable();
            $table->unsignedTinyInteger('round_number')->nullable();
            $table->unsignedTinyInteger('answered_count');
            $table->unsignedTinyInteger('correct_count');
            $table->boolean('passed');
            $table->date('local_date');
            $table->string('from_state', 12)->nullable();
            $table->string('to_state', 12);
            $table->timestamp('occurred_at', 6);

            $table->unique(['learning_run_id', 'round_number', 'learning_concept_id'], 'learning_concept_evidence_round_unique');
            $table->unique(['id', 'student_user_id', 'learning_concept_id'], 'learning_concept_evidence_scope_unique');
            $table->unique(['id', 'student_user_id', 'learning_concept_id', 'passed'], 'learning_concept_evidence_reward_scope_unique');
            $table->index(['student_user_id', 'learning_concept_id', 'occurred_at', 'id'], 'learning_concept_evidence_fold_index');

            $table->index('student_user_id', 'learning_concept_evidence_profile_fk_index');
            $table->foreign('student_user_id', 'learning_concept_evidence_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $table->index(['learning_concept_id', 'subject_id'], 'learning_concept_evidence_concept_fk_index');
            $table->foreign(['learning_concept_id', 'subject_id'], 'learning_concept_evidence_concept_fk')
                ->references(['id', 'subject_id'])->on('learning_concepts')->restrictOnDelete();

            $table->index(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_concept_evidence_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_concept_evidence_run_fk')
                ->references(['id', 'student_user_id', 'subject_id'])->on('learning_runs')->restrictOnDelete();
        });

        $states = "'learning', 'provisional', 'mastered', 'struggling'";
        $checks = [
            'source' => "`source` in ('check_round')",
            'source_ref' => "(`source` = 'check_round') = (`learning_run_id` is not null and `round_number` is not null)",
            'round' => '`round_number` is null or `round_number` between 1 and 2',
            'counts' => '`answered_count` between 1 and 5 and `correct_count` <= `answered_count`',
            'states' => "(`from_state` is null or `from_state` in ({$states})) and `to_state` in ({$states})",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_concept_evidence` add constraint `learning_concept_evidence_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_concept_evidence');
    }
};

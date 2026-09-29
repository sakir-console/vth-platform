<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L10, D-193): the append-only star ledger. One row per award,
 * written in the transaction of the event that earns it, unique per
 * (student, reason, reference), so nothing is counted twice. The keys
 * prove that an answer star names a correct evidence answer of the same
 * run and student by its question lineage, a mastery or refresher star a
 * passed evidence row of its concept, and a walk star its walk's root
 * concept. The total is a sum, never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_star_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('student_user_id');
            $table->ulid('learning_run_id');
            $table->ulid('subject_id');
            $table->string('reason', 20);
            $table->char('award_ref', 26);
            $table->unsignedTinyInteger('amount');
            $table->char('learning_response_id', 26)->nullable();
            $table->boolean('response_correct')->nullable();
            $table->boolean('response_evidence')->nullable();
            $table->char('response_lineage_id', 26)->nullable();
            $table->char('learning_concept_evidence_id', 26)->nullable();
            $table->char('learning_concept_id', 26)->nullable();
            $table->boolean('evidence_passed')->nullable();
            $table->char('learning_remediation_id', 26)->nullable();
            $table->date('local_date');
            $table->timestamp('occurred_at', 6);

            $table->unique(['student_user_id', 'reason', 'award_ref'], 'learning_star_events_award_unique');
            $table->unique(['student_user_id', 'reason', 'learning_concept_id', 'local_date'], 'learning_star_events_concept_day_unique');
            $table->index(['student_user_id', 'local_date'], 'learning_star_events_day_index');

            $table->index('student_user_id', 'learning_star_events_profile_fk_index');
            $table->foreign('student_user_id', 'learning_star_events_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $table->index(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_star_events_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'subject_id'], 'learning_star_events_run_fk')
                ->references(['id', 'student_user_id', 'subject_id'])->on('learning_runs')->restrictOnDelete();

            $response = ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'response_lineage_id'];
            $table->index($response, 'learning_star_events_response_fk_index');
            $table->foreign($response, 'learning_star_events_response_fk')
                ->references(['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id'])->on('learning_responses')->restrictOnDelete();

            $evidence = ['learning_concept_evidence_id', 'student_user_id', 'learning_concept_id', 'evidence_passed'];
            $table->index($evidence, 'learning_star_events_evidence_fk_index');
            $table->foreign($evidence, 'learning_star_events_evidence_fk')
                ->references(['id', 'student_user_id', 'learning_concept_id', 'passed'])->on('learning_concept_evidence')->restrictOnDelete();

            $walk = ['learning_remediation_id', 'student_user_id', 'subject_id', 'award_ref'];
            $table->index($walk, 'learning_star_events_remediation_fk_index');
            $table->foreign($walk, 'learning_star_events_remediation_fk')
                ->references(['id', 'student_user_id', 'subject_id', 'root_learning_concept_id'])->on('learning_remediations')->restrictOnDelete();
        });

        $checks = [
            'reason' => "`reason` in ('correct_answer', 'lesson_finished', 'review_passed', 'concept_mastered', 'foundation_fixed')",
            'amount' => '`amount` between 1 and 20',
            'answer' => "((`reason` = 'correct_answer') = (`learning_response_id` is not null))"
                .' and ((`learning_response_id` is null) = (`response_correct` is null))'
                .' and ((`learning_response_id` is null) = (`response_evidence` is null))'
                .' and ((`learning_response_id` is null) = (`response_lineage_id` is null))'
                .' and (`learning_response_id` is null or (`response_correct` = true and `response_evidence` = true and `award_ref` = `response_lineage_id`))',
            'evidence' => "((`reason` in ('concept_mastered', 'review_passed')) = (`learning_concept_evidence_id` is not null))"
                .' and ((`learning_concept_evidence_id` is null) = (`learning_concept_id` is null))'
                .' and ((`learning_concept_evidence_id` is null) = (`evidence_passed` is null))'
                .' and (`evidence_passed` is null or `evidence_passed` = true)'
                ." and (`reason` <> 'concept_mastered' or `award_ref` = `learning_concept_id`)",
            'remediation' => "(`reason` = 'foundation_fixed') = (`learning_remediation_id` is not null)",
            'review' => "`reason` <> 'review_passed' or `award_ref` = `learning_run_id`",
            'ref' => "regexp_like(`award_ref`, '^[0-9a-hjkmnp-tv-z]{26}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_star_events` add constraint `learning_star_events_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_star_events');
    }
};

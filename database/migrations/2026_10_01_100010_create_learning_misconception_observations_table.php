<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (L12, D-204): the append-only misconception observations, the
 * only input of misconception states. Written only by AnswerQuestion inside
 * the learner transaction, one row per (evidence answer, misconception):
 * `hit` for the link a wrong answer matches, `clean` for a misconception
 * linked on a correctly answered question. The keys prove the run's
 * institute, class subject and subject, that the answer is an evidence
 * answer of that run and student with its stored correctness and lineage,
 * that the question is the one answered, and that the link belongs to that
 * question and names this misconception of the row's subject. Learner times
 * carry microseconds (D-170).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_misconception_observations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('student_user_id');
            $table->ulid('institute_id');
            $table->ulid('class_subject_id');
            $table->ulid('subject_id');
            $table->ulid('learning_misconception_id');
            $table->string('outcome', 8);
            $table->ulid('learning_run_id');
            $table->ulid('content_version_id');
            $table->ulid('learning_response_id');
            $table->boolean('response_correct');
            $table->boolean('response_evidence');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->ulid('content_check_misconception_link_id');
            $table->date('local_date');
            $table->timestamp('occurred_at', 6);

            $table->unique(['learning_response_id', 'learning_misconception_id'], 'learning_misconception_observations_response_unique');
            $table->index(['student_user_id', 'learning_misconception_id', 'local_date'], 'learning_misconception_observations_student_index');
            $table->index(['institute_id', 'class_subject_id', 'local_date'], 'learning_misconception_observations_class_index');
            $table->index(['student_user_id', 'institute_id', 'local_date'], 'learning_misconception_observations_guardian_index');

            $table->foreign('student_user_id', 'learning_misconception_observations_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $table->index(['learning_misconception_id', 'subject_id'], 'learning_misconception_observations_misconception_fk_index');
            $table->foreign(['learning_misconception_id', 'subject_id'], 'learning_misconception_observations_misconception_fk')
                ->references(['id', 'subject_id'])->on('learning_misconceptions')->restrictOnDelete();

            $runScope = ['learning_run_id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'];
            $table->index($runScope, 'learning_misconception_observations_run_scope_fk_index');
            $table->foreign($runScope, 'learning_misconception_observations_run_scope_fk')
                ->references(['id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'])->on('learning_runs')->restrictOnDelete();

            $table->index(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_misconception_observations_run_version_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_misconception_observations_run_version_fk')
                ->references(['id', 'student_user_id', 'content_version_id'])->on('learning_runs')->restrictOnDelete();

            $response = ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'question_lineage_id'];
            $table->index($response, 'learning_misconception_observations_response_fk_index');
            $table->foreign($response, 'learning_misconception_observations_response_fk')
                ->references(['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id'])->on('learning_responses')->restrictOnDelete();

            $question = ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'];
            $table->index($question, 'learning_misconception_observations_question_fk_index');
            $table->foreign($question, 'learning_misconception_observations_question_fk')
                ->references(['id', 'content_version_id', 'type', 'lineage_id'])->on('content_check_questions')->restrictOnDelete();

            $link = ['content_check_misconception_link_id', 'content_check_question_id', 'learning_misconception_id'];
            $table->index($link, 'learning_misconception_observations_link_fk_index');
            $table->foreign($link, 'learning_misconception_observations_link_fk')
                ->references(['id', 'content_check_question_id', 'learning_misconception_id'])->on('content_check_misconception_links')->restrictOnDelete();
        });

        $checks = [
            'outcome' => "`outcome` in ('hit', 'clean')",
            'type' => "`question_type` in ('choice', 'blank', 'number')",
            'evidence' => '`response_evidence` = true',
            'outcome_answer' => "(`outcome` = 'clean') = (`response_correct` = true)",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_misconception_observations` add constraint `learning_misconception_observations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_misconception_observations');
    }
};

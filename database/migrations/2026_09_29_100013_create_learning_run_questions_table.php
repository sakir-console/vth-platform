<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L4): the check questions drawn into a round of a run. Insert
 * only. The keys prove that a drawn question belongs to the run's pinned
 * content version, with its recorded type, lineage and concept; the
 * response scope key is the parent of the one answer to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_run_questions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('learning_run_id');
            $table->ulid('student_user_id');
            $table->ulid('content_version_id');
            $table->unsignedTinyInteger('round_number');
            $table->unsignedTinyInteger('position');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->ulid('learning_concept_id');
            $table->timestamp('created_at', 6);

            $table->unique(['learning_run_id', 'round_number', 'position'], 'learning_run_questions_slot_unique');
            $table->unique(['learning_run_id', 'round_number', 'content_check_question_id'], 'learning_run_questions_question_unique');
            $table->unique(
                ['id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'],
                'learning_run_questions_response_scope_unique',
            );

            $table->index(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_run_questions_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_run_questions_run_fk')
                ->references(['id', 'student_user_id', 'content_version_id'])->on('learning_runs')->restrictOnDelete();

            $question = ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'];
            $table->index($question, 'learning_run_questions_question_fk_index');
            $table->foreign($question, 'learning_run_questions_question_fk')
                ->references(['id', 'content_version_id', 'type', 'lineage_id'])->on('content_check_questions')->restrictOnDelete();

            $table->index(['content_check_question_id', 'learning_concept_id'], 'learning_run_questions_concept_fk_index');
            $table->foreign(['content_check_question_id', 'learning_concept_id'], 'learning_run_questions_concept_fk')
                ->references(['content_check_question_id', 'learning_concept_id'])->on('content_check_question_concepts')->restrictOnDelete();
        });

        DB::statement('alter table `learning_run_questions` add constraint `learning_run_questions_round_check` check (`round_number` between 1 and 2)');
        DB::statement('alter table `learning_run_questions` add constraint `learning_run_questions_position_check` check (`position` between 1 and 5)');
        DB::statement("alter table `learning_run_questions` add constraint `learning_run_questions_type_check` check (`question_type` in ('choice', 'number', 'match', 'order', 'blank'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_run_questions');
    }
};

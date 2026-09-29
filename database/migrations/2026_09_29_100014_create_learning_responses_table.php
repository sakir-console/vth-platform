<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L5): the append-only answers of a student, one per drawn
 * question. A choice or blank answer names its option, and the option key
 * makes the stored correctness equal the option's. A match or order answer
 * stores only item positions (for example 2,3,1); number, match and order
 * correctness are Action guarantees. is_evidence marks the answers that
 * count for mastery (D-155). No free text is ever stored (D-166).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_responses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('learning_run_question_id');
            $table->ulid('learning_run_id');
            $table->ulid('student_user_id');
            $table->unsignedTinyInteger('round_number');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->ulid('learning_concept_id');
            $table->char('option_id', 26)->nullable();
            $table->integer('number_value')->nullable();
            $table->string('arrangement', 16)->nullable();
            $table->boolean('is_correct');
            $table->boolean('is_evidence');
            $table->char('request_key', 36);
            $table->date('answered_on');
            $table->timestamp('occurred_at', 6);

            $table->unique('learning_run_question_id', 'learning_responses_question_unique');
            $table->unique(['learning_run_id', 'request_key'], 'learning_responses_key_unique');
            $table->unique(['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id'], 'learning_responses_reward_scope_unique');
            $table->index(['student_user_id', 'question_lineage_id', 'answered_on'], 'learning_responses_eligibility_index');
            $table->index(['student_user_id', 'occurred_at'], 'learning_responses_student_index');
            $table->index(['student_user_id', 'answered_on'], 'learning_responses_day_index');

            $drawn = ['learning_run_question_id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'];
            $table->index($drawn, 'learning_responses_run_question_fk_index');
            $table->foreign($drawn, 'learning_responses_run_question_fk')
                ->references(['id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'])
                ->on('learning_run_questions')->restrictOnDelete();

            $table->index(['option_id', 'content_check_question_id', 'is_correct'], 'learning_responses_option_fk_index');
            $table->foreign(['option_id', 'content_check_question_id', 'is_correct'], 'learning_responses_option_fk')
                ->references(['id', 'content_check_question_id', 'is_correct'])->on('content_check_options')->restrictOnDelete();
        });

        $checks = [
            'type' => "`question_type` in ('choice', 'number', 'match', 'order', 'blank')",
            'answer' => "((`question_type` in ('choice', 'blank')) = (`option_id` is not null))"
                ." and ((`question_type` = 'number') = (`number_value` is not null))"
                ." and ((`question_type` in ('match', 'order')) = (`arrangement` is not null))",
            'arrangement' => "`arrangement` is null or regexp_like(`arrangement`, '^[1-5](,[1-5]){2,4}$', 'c')",
            'number_range' => '`number_value` is null or `number_value` between -99999 and 99999',
            'round' => '`round_number` between 1 and 2',
            'uuid' => "regexp_like(`request_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_responses` add constraint `learning_responses_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_responses');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A4, D-208): the append-only final answers of an in-app attempt,
 * one per item, a learner table (D-170). The keys prove that the answer
 * belongs to its attempt and to an item of the same assessment with its
 * question, type and lineage, and that a choice or blank answer's stored
 * correctness equals the option's (MATCH SIMPLE for the other types). The
 * answer shapes are the Phase 4 learning_responses CHECKs verbatim. No free
 * text is ever stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('assessment_attempt_id');
            $table->ulid('assessment_id');
            $table->ulid('student_user_id');
            $table->ulid('assessment_item_id');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->char('option_id', 26)->nullable();
            $table->integer('number_value')->nullable();
            $table->string('arrangement', 16)->nullable();
            $table->boolean('is_correct');
            $table->char('request_key', 36);
            $table->date('answered_on');
            $table->timestamp('occurred_at', 6);

            $table->unique(['assessment_attempt_id', 'assessment_item_id'], 'assessment_answers_item_unique');
            $table->unique(['assessment_attempt_id', 'request_key'], 'assessment_answers_key_unique');
            $table->index(['student_user_id', 'answered_on'], 'assessment_answers_student_index');

            $attempt = ['assessment_attempt_id', 'assessment_id', 'student_user_id'];
            $table->index($attempt, 'assessment_answers_attempt_fk_index');
            $table->foreign($attempt, 'assessment_answers_attempt_fk')
                ->references(['id', 'assessment_id', 'student_user_id'])->on('assessment_attempts')->restrictOnDelete();

            $item = ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'];
            $table->index($item, 'assessment_answers_item_fk_index');
            $table->foreign($item, 'assessment_answers_item_fk')
                ->references(['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'])->on('assessment_items')->restrictOnDelete();

            $table->index(['option_id', 'content_check_question_id', 'is_correct'], 'assessment_answers_option_fk_index');
            $table->foreign(['option_id', 'content_check_question_id', 'is_correct'], 'assessment_answers_option_fk')
                ->references(['id', 'content_check_question_id', 'is_correct'])->on('content_check_options')->restrictOnDelete();
        });

        $checks = [
            'type' => "`question_type` in ('choice', 'number', 'match', 'order', 'blank')",
            'answer' => "((`question_type` in ('choice', 'blank')) = (`option_id` is not null))"
                ." and ((`question_type` = 'number') = (`number_value` is not null))"
                ." and ((`question_type` in ('match', 'order')) = (`arrangement` is not null))",
            'arrangement' => "`arrangement` is null or regexp_like(`arrangement`, '^[1-5](,[1-5]){2,4}$', 'c')",
            'number_range' => '`number_value` is null or `number_value` between -99999 and 99999',
            'uuid' => "regexp_like(`request_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessment_answers` add constraint `assessment_answers_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_answers');
    }
};

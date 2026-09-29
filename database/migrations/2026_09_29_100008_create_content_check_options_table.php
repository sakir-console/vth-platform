<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T4): the options of a choice question and the word tiles of a
 * blank question. The question type is copied into the key, so options
 * exist on no other type. The generated column allows at most one correct
 * option per question; (id, question, is_correct) is the parent key that
 * makes a stored learner answer's correctness equal the option's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_options', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8)->default('choice');
            $table->ulid('lineage_id');
            $table->unsignedTinyInteger('position');
            $table->boolean('is_correct');
            $table->char('correct_question_id', 26)->nullable()->storedAs('(case when `is_correct` then `content_check_question_id` end)');
            $table->timestamps();

            $table->unique(['content_check_question_id', 'lineage_id'], 'content_check_options_lineage_unique');
            $table->unique(['id', 'content_check_question_id', 'is_correct'], 'content_check_options_answer_scope_unique');
            $table->unique('correct_question_id', 'content_check_options_correct_unique');
            $table->index(['content_check_question_id', 'question_type'], 'content_check_options_question_fk_index');
            $table->foreign(['content_check_question_id', 'question_type'], 'content_check_options_question_fk')
                ->references(['id', 'type'])->on('content_check_questions')->restrictOnDelete();
            $table->index(['content_check_question_id', 'position'], 'content_check_options_order_index');
        });

        DB::statement("alter table `content_check_options` add constraint `content_check_options_type_check` check (`question_type` in ('choice', 'blank'))");
        DB::statement('alter table `content_check_options` add constraint `content_check_options_position_check` check (`position` between 1 and 4)');
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_options');
    }
};

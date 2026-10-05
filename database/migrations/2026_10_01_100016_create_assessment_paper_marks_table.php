<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A6, D-209): what one child wrote for one item of a paper
 * assessment: a letter (the option), a whole number, or nothing
 * (`no_answer`, named so it is never confused with the `blank` question
 * type). The keys prove that marks exist only on an `entered` sheet (and a
 * sheet cannot become `absent` while it has marks), that the item belongs
 * to the same assessment with its question, type and lineage, and that a
 * letter's stored correctness equals the option's (MATCH SIMPLE). Replaced
 * whole by each sheet save under the assessment lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_paper_marks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('assessment_paper_sheet_id');
            $table->string('sheet_status', 8)->default('entered');
            $table->ulid('assessment_id');
            $table->ulid('assessment_item_id');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->char('option_id', 26)->nullable();
            $table->integer('number_value')->nullable();
            $table->boolean('no_answer');
            $table->boolean('is_correct');
            $table->timestamp('created_at');

            $table->unique(['assessment_paper_sheet_id', 'assessment_item_id'], 'assessment_paper_marks_item_unique');

            $sheet = ['assessment_paper_sheet_id', 'assessment_id', 'sheet_status'];
            $table->index($sheet, 'assessment_paper_marks_sheet_fk_index');
            $table->foreign($sheet, 'assessment_paper_marks_sheet_fk')
                ->references(['id', 'assessment_id', 'status'])->on('assessment_paper_sheets')->restrictOnDelete();

            $item = ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'];
            $table->index($item, 'assessment_paper_marks_item_fk_index');
            $table->foreign($item, 'assessment_paper_marks_item_fk')
                ->references(['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'])->on('assessment_items')->restrictOnDelete();

            $table->index(['option_id', 'content_check_question_id', 'is_correct'], 'assessment_paper_marks_option_fk_index');
            $table->foreign(['option_id', 'content_check_question_id', 'is_correct'], 'assessment_paper_marks_option_fk')
                ->references(['id', 'content_check_question_id', 'is_correct'])->on('content_check_options')->restrictOnDelete();
        });

        $checks = [
            'sheet_status' => "`sheet_status` = 'entered'",
            'type' => "`question_type` in ('choice', 'blank', 'number')",
            'one_answer' => '(`no_answer` + (`option_id` is not null) + (`number_value` is not null)) = 1',
            'shape' => "(`option_id` is null or `question_type` in ('choice', 'blank')) and (`number_value` is null or `question_type` = 'number')",
            'no_answer_wrong' => '`no_answer` = false or `is_correct` = false',
            'number_range' => '`number_value` is null or `number_value` between -99999 and 99999',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessment_paper_marks` add constraint `assessment_paper_marks_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_paper_marks');
    }
};

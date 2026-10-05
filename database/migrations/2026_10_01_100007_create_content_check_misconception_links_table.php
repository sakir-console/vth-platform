<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (T10, D-202): a wrong answer of a check question linked to a
 * misconception: a wrong option or word tile of a choice or blank
 * question, or an expected wrong number of a number question. Rows of a
 * content version. The keys prove that the link carries its version's
 * curriculum pin, that the question belongs to the version and has the
 * stored type, that an option belongs to the question and is wrong
 * (is_correct = false in the key; MATCH SIMPLE for number links), and that
 * the misconception is declared in the pinned curriculum version. Draft
 * rows are detached before option writes and the re-pin and re-attached
 * after them; published rows are immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_misconception_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_version_id');
            $table->ulid('curriculum_version_id');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('content_check_option_id', 26)->nullable();
            $table->boolean('option_correct')->nullable();
            $table->integer('number_value')->nullable();
            $table->ulid('learning_misconception_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique('content_check_option_id', 'content_check_misconception_links_option_unique');
            $table->unique(['content_check_question_id', 'number_value'], 'content_check_misconception_links_number_unique');
            $table->unique(['id', 'content_check_question_id', 'learning_misconception_id'], 'content_check_misconception_links_scope_unique');
            $table->index(['learning_misconception_id', 'content_version_id'], 'content_check_misconception_links_lookup_index');

            $table->index(['content_version_id', 'curriculum_version_id'], 'content_check_misconception_links_version_fk_index');
            $table->foreign(['content_version_id', 'curriculum_version_id'], 'content_check_misconception_links_version_fk')
                ->references(['id', 'curriculum_version_id'])->on('content_versions')->restrictOnDelete();
            $table->index(['content_check_question_id', 'content_version_id'], 'content_check_misconception_links_question_fk_index');
            $table->foreign(['content_check_question_id', 'content_version_id'], 'content_check_misconception_links_question_fk')
                ->references(['id', 'content_version_id'])->on('content_check_questions')->restrictOnDelete();
            $table->index(['content_check_question_id', 'question_type'], 'content_check_misconception_links_type_fk_index');
            $table->foreign(['content_check_question_id', 'question_type'], 'content_check_misconception_links_type_fk')
                ->references(['id', 'type'])->on('content_check_questions')->restrictOnDelete();
            $table->index(['content_check_option_id', 'content_check_question_id', 'option_correct'], 'content_check_misconception_links_option_fk_index');
            $table->foreign(['content_check_option_id', 'content_check_question_id', 'option_correct'], 'content_check_misconception_links_option_fk')
                ->references(['id', 'content_check_question_id', 'is_correct'])->on('content_check_options')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'learning_misconception_id'], 'content_check_misconception_links_misconception_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_misconception_id'], 'content_check_misconception_links_misconception_fk')
                ->references(['curriculum_version_id', 'learning_misconception_id'])->on('curriculum_version_misconceptions')->restrictOnDelete();
        });

        $checks = [
            'type' => "`question_type` in ('choice', 'blank', 'number')",
            'answer' => "((`question_type` in ('choice', 'blank')) = (`content_check_option_id` is not null))"
                ." and ((`question_type` = 'number') = (`number_value` is not null))"
                .' and ((`content_check_option_id` is null) = (`option_correct` is null))',
            'wrong_option' => '`option_correct` is null or `option_correct` = false',
            'number_range' => '`number_value` is null or `number_value` between -99999 and 99999',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_check_misconception_links` add constraint `content_check_misconception_links_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_misconception_links');
    }
};

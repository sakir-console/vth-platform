<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A2, D-207): the bank questions of an assessment, pinned to exact
 * question rows. The keys prove that each item is a real question of a
 * question-set content of the assessment's curriculum, with its recorded
 * version, type, lineage and concept; the CHECKs that only question sets
 * are used and that a paper item is choice, blank or number. One lineage
 * once per assessment. Draft items are replaced by the draft save under
 * the assessment lock; published items are never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('assessment_id');
            $table->string('delivery', 8);
            $table->ulid('curriculum_id');
            $table->unsignedTinyInteger('position');
            $table->ulid('content_id');
            $table->string('content_anchor', 8);
            $table->string('content_kind', 16);
            $table->ulid('content_version_id');
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->char('question_lineage_id', 26);
            $table->ulid('learning_concept_id');
            $table->timestamp('created_at');

            $table->unique(['assessment_id', 'position'], 'assessment_items_position_unique');
            $table->unique(['assessment_id', 'question_lineage_id'], 'assessment_items_lineage_unique');
            $table->unique(['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'], 'assessment_items_answer_scope_unique');

            $table->index(['assessment_id', 'curriculum_id', 'delivery'], 'assessment_items_assessment_fk_index');
            $table->foreign(['assessment_id', 'curriculum_id', 'delivery'], 'assessment_items_assessment_fk')
                ->references(['id', 'curriculum_id', 'delivery'])->on('assessments')->restrictOnDelete();

            $table->index(['content_id', 'curriculum_id', 'content_anchor'], 'assessment_items_content_fk_index');
            $table->foreign(['content_id', 'curriculum_id', 'content_anchor'], 'assessment_items_content_fk')
                ->references(['id', 'curriculum_id', 'anchor'])->on('contents')->restrictOnDelete();

            $table->index(['content_id', 'content_kind'], 'assessment_items_kind_fk_index');
            $table->foreign(['content_id', 'content_kind'], 'assessment_items_kind_fk')
                ->references(['id', 'kind'])->on('contents')->restrictOnDelete();

            $table->index(['content_version_id', 'content_id'], 'assessment_items_version_fk_index');
            $table->foreign(['content_version_id', 'content_id'], 'assessment_items_version_fk')
                ->references(['id', 'content_id'])->on('content_versions')->restrictOnDelete();

            $question = ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'];
            $table->index($question, 'assessment_items_question_fk_index');
            $table->foreign($question, 'assessment_items_question_fk')
                ->references(['id', 'content_version_id', 'type', 'lineage_id'])->on('content_check_questions')->restrictOnDelete();

            $table->index(['content_check_question_id', 'learning_concept_id'], 'assessment_items_concept_fk_index');
            $table->foreign(['content_check_question_id', 'learning_concept_id'], 'assessment_items_concept_fk')
                ->references(['content_check_question_id', 'learning_concept_id'])->on('content_check_question_concepts')->restrictOnDelete();
        });

        $checks = [
            'position' => '`position` between 1 and 20',
            'delivery' => "`delivery` in ('in_app', 'paper')",
            'type' => "`question_type` in ('choice', 'number', 'match', 'order', 'blank')",
            'paper' => "`delivery` = 'in_app' or `question_type` in ('choice', 'blank', 'number')",
            'kind' => "`content_kind` = 'question_set'",
            'anchor' => "`content_anchor` in ('topic', 'concept')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessment_items` add constraint `assessment_items_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_items');
    }
};

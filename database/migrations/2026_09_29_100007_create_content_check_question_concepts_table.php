<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T3): the single concept a check question assesses. The concept
 * key is the lesson version's own content_version_concepts row, so a
 * question can only assess a concept its lesson declares (C1, D-151). A
 * link row rewritten by every draft save; (question, concept) is the parent
 * key of a drawn learner question.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_question_concepts', function (Blueprint $table) {
            $table->ulid('content_check_question_id')->primary();
            $table->ulid('content_version_id');
            $table->ulid('learning_concept_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['content_check_question_id', 'learning_concept_id'], 'content_check_question_concepts_scope_unique');
            $table->index(['content_check_question_id', 'content_version_id'], 'content_check_question_concepts_question_fk_index');
            $table->foreign(['content_check_question_id', 'content_version_id'], 'content_check_question_concepts_question_fk')
                ->references(['id', 'content_version_id'])->on('content_check_questions')->restrictOnDelete();
            $table->index(['content_version_id', 'learning_concept_id'], 'content_check_question_concepts_concept_fk_index');
            $table->foreign(['content_version_id', 'learning_concept_id'], 'content_check_question_concepts_concept_fk')
                ->references(['content_version_id', 'learning_concept_id'])->on('content_version_concepts')->restrictOnDelete();
            $table->index(['learning_concept_id', 'content_version_id'], 'content_check_question_concepts_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_question_concepts');
    }
};

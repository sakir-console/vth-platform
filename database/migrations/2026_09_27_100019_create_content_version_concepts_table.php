<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T19): the concepts a lesson version teaches. Both composite keys
 * carry the version's curriculum pin, so a concept outside the pinned
 * curriculum version can never be linked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_version_concepts', function (Blueprint $table) {
            $table->ulid('content_version_id');
            $table->ulid('curriculum_version_id');
            $table->ulid('learning_concept_id');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['content_version_id', 'learning_concept_id']);
            $table->index(['content_version_id', 'curriculum_version_id'], 'content_version_concepts_version_fk_index');
            $table->foreign(['content_version_id', 'curriculum_version_id'], 'content_version_concepts_version_fk')
                ->references(['id', 'curriculum_version_id'])->on('content_versions')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'learning_concept_id'], 'content_version_concepts_concept_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_concept_id'], 'content_version_concepts_concept_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_version_concepts');
    }
};

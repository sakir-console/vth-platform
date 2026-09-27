<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T12): which concepts a topic introduces or practises, per
 * version. The generated column allows at most one introducing topic per
 * concept in a version. Written only by the document save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_topic_concepts', function (Blueprint $table) {
            $table->ulid('curriculum_version_id');
            $table->ulid('curriculum_topic_id');
            $table->ulid('learning_concept_id');
            $table->string('relation', 16);
            $table->char('introduces_concept_id', 26)->nullable()->storedAs("(case when `relation` = 'introduces' then `learning_concept_id` end)");
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['curriculum_topic_id', 'learning_concept_id']);
            $table->index(['curriculum_topic_id', 'curriculum_version_id'], 'curriculum_topic_concepts_topic_fk_index');
            $table->foreign(['curriculum_topic_id', 'curriculum_version_id'], 'curriculum_topic_concepts_topic_fk')
                ->references(['id', 'curriculum_version_id'])->on('curriculum_topics')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'learning_concept_id'], 'curriculum_topic_concepts_concept_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_concept_id'], 'curriculum_topic_concepts_concept_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();
            $table->unique(['curriculum_version_id', 'introduces_concept_id'], 'curriculum_topic_concepts_introduces_unique');
        });

        DB::statement("alter table `curriculum_topic_concepts` add constraint `curriculum_topic_concepts_relation_check` check (`relation` in ('introduces', 'practises'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_topic_concepts');
    }
};

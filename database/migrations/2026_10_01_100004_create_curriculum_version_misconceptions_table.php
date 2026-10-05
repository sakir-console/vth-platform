<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (C2, D-201): a misconception declared by a curriculum version,
 * under one of that version's own concepts. Both registry keys carry the
 * subject, so a misconception of another subject can never enter the
 * version. (curriculum_version_id, learning_misconception_id) is the parent
 * key of wrong-answer links and practice runs; the concept scope key is the
 * parent key of practice targets. Draft rows are rewritten by the outline
 * save; published rows are immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_version_misconceptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_version_id');
            $table->ulid('subject_id');
            $table->ulid('learning_misconception_id');
            $table->ulid('learning_concept_id');
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['curriculum_version_id', 'learning_misconception_id'], 'curriculum_version_misconceptions_misconception_unique');
            $table->unique(['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'], 'curriculum_version_misconceptions_concept_scope_unique');
            $table->unique(['curriculum_version_id', 'position'], 'curriculum_version_misconceptions_position_unique');

            $table->index(['curriculum_version_id', 'subject_id'], 'curriculum_version_misconceptions_version_fk_index');
            $table->foreign(['curriculum_version_id', 'subject_id'], 'curriculum_version_misconceptions_version_fk')
                ->references(['id', 'subject_id'])->on('curriculum_versions')->restrictOnDelete();
            $table->index(['learning_misconception_id', 'subject_id'], 'curriculum_version_misconceptions_registry_fk_index');
            $table->foreign(['learning_misconception_id', 'subject_id'], 'curriculum_version_misconceptions_registry_fk')
                ->references(['id', 'subject_id'])->on('learning_misconceptions')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'learning_concept_id'], 'curriculum_version_misconceptions_concept_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_concept_id'], 'curriculum_version_misconceptions_concept_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();
        });

        DB::statement('alter table `curriculum_version_misconceptions` add constraint `curriculum_version_misconceptions_position_check` check (`position` between 1 and 300)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_version_misconceptions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T13): the version-scoped prerequisite graph: a concept requires
 * another concept of the same version. Self edges are refused here; cycles
 * are refused by PrerequisiteGraph before any row is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_concept_prerequisites', function (Blueprint $table) {
            $table->ulid('curriculum_version_id');
            $table->ulid('learning_concept_id');
            $table->ulid('prerequisite_concept_id');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['curriculum_version_id', 'learning_concept_id', 'prerequisite_concept_id']);
            $table->foreign(['curriculum_version_id', 'learning_concept_id'], 'curriculum_concept_prerequisites_concept_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'prerequisite_concept_id'], 'curriculum_concept_prerequisites_required_fk_index');
            $table->foreign(['curriculum_version_id', 'prerequisite_concept_id'], 'curriculum_concept_prerequisites_required_fk')
                ->references(['curriculum_version_id', 'learning_concept_id'])->on('curriculum_version_concepts')->restrictOnDelete();
        });

        DB::statement('alter table `curriculum_concept_prerequisites` add constraint `curriculum_concept_prerequisites_distinct_check` check (`learning_concept_id` <> `prerequisite_concept_id`)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_concept_prerequisites');
    }
};

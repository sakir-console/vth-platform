<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T10): a registry concept as a curriculum version uses it: its
 * role (taught here, or a foundation from a lower class with its level) and
 * position. Both composite keys carry the subject, so a concept of another
 * subject can never enter the version. (curriculum_version_id,
 * learning_concept_id) is the parent key for topic links, prerequisite edges
 * and lesson concepts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_version_concepts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_version_id');
            $table->ulid('subject_id');
            $table->ulid('learning_concept_id');
            $table->string('role', 16);
            $table->unsignedTinyInteger('level_number')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['curriculum_version_id', 'subject_id'], 'curriculum_version_concepts_version_fk_index');
            $table->foreign(['curriculum_version_id', 'subject_id'], 'curriculum_version_concepts_version_fk')
                ->references(['id', 'subject_id'])->on('curriculum_versions')->restrictOnDelete();
            $table->index(['learning_concept_id', 'subject_id'], 'curriculum_version_concepts_concept_fk_index');
            $table->foreign(['learning_concept_id', 'subject_id'], 'curriculum_version_concepts_concept_fk')
                ->references(['id', 'subject_id'])->on('learning_concepts')->restrictOnDelete();
            $table->unique(['curriculum_version_id', 'learning_concept_id'], 'curriculum_version_concepts_concept_unique');
        });

        DB::statement("alter table `curriculum_version_concepts` add constraint `curriculum_version_concepts_role_check` check (`role` in ('taught', 'foundation'))");
        DB::statement('alter table `curriculum_version_concepts` add constraint `curriculum_version_concepts_level_check` check (`level_number` is null or `level_number` between 1 and 12)');
        DB::statement("alter table `curriculum_version_concepts` add constraint `curriculum_version_concepts_role_level_check` check (`role` = 'foundation' or `level_number` is null)");
        DB::statement('alter table `curriculum_version_concepts` add constraint `curriculum_version_concepts_position_check` check (`position` between 1 and 200)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_version_concepts');
    }
};

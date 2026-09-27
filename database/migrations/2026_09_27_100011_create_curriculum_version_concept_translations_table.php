<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T11): the name and description of a version concept per locale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_version_concept_translations', function (Blueprint $table) {
            $table->ulid('curriculum_version_concept_id');
            $table->string('locale', 8);
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->primary(['curriculum_version_concept_id', 'locale']);
            $table->foreign('curriculum_version_concept_id', 'curriculum_version_concept_translations_fk')
                ->references('id')->on('curriculum_version_concepts')->restrictOnDelete();
        });

        DB::statement("alter table `curriculum_version_concept_translations` add constraint `curriculum_version_concept_translations_locale_check` check (`locale` in ('bn', 'en'))");
        DB::statement('alter table `curriculum_version_concept_translations` add constraint `curriculum_version_concept_translations_name_check` check (char_length(`name`) between 1 and 120)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_version_concept_translations');
    }
};

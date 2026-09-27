<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T08): a textbook exercise ("Page 28 · Problem 3") of a topic. The
 * label is stored normalised (Bengali digits as ASCII) and compared
 * byte-wise. (id, curriculum_topic_id) is the parent key lessons anchor to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_exercises', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_version_id');
            $table->ulid('curriculum_topic_id');
            $table->ulid('lineage_id');
            $table->unsignedSmallInteger('page_number');
            $table->string('label', 24)->collation('utf8mb4_bin');
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['curriculum_topic_id', 'curriculum_version_id', 'position'], 'curriculum_exercises_topic_fk_index');
            $table->foreign(['curriculum_topic_id', 'curriculum_version_id'], 'curriculum_exercises_topic_fk')
                ->references(['id', 'curriculum_version_id'])->on('curriculum_topics')->restrictOnDelete();
            $table->unique(['curriculum_version_id', 'lineage_id'], 'curriculum_exercises_lineage_unique');
            $table->unique(['id', 'curriculum_topic_id'], 'curriculum_exercises_topic_scope_unique');
            $table->index(['curriculum_version_id', 'page_number'], 'curriculum_exercises_page_index');
        });

        DB::statement('alter table `curriculum_exercises` add constraint `curriculum_exercises_page_check` check (`page_number` between 1 and 999)');
        DB::statement('alter table `curriculum_exercises` add constraint `curriculum_exercises_label_check` check (char_length(`label`) between 1 and 24)');
        DB::statement('alter table `curriculum_exercises` add constraint `curriculum_exercises_position_check` check (`position` between 1 and 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_exercises');
    }
};

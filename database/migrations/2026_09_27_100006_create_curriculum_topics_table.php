<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T06): a topic of a chapter. The composite key keeps the topic
 * inside its chapter's version; a topic may move between chapters of the
 * same draft and keeps its id and lineage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_topics', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_version_id');
            $table->ulid('curriculum_chapter_id');
            $table->ulid('lineage_id');
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('page_start')->nullable();
            $table->unsignedSmallInteger('page_end')->nullable();
            $table->timestamps();

            $table->index(['curriculum_chapter_id', 'curriculum_version_id', 'position'], 'curriculum_topics_chapter_fk_index');
            $table->foreign(['curriculum_chapter_id', 'curriculum_version_id'], 'curriculum_topics_chapter_fk')
                ->references(['id', 'curriculum_version_id'])->on('curriculum_chapters')->restrictOnDelete();
            $table->unique(['curriculum_version_id', 'lineage_id'], 'curriculum_topics_lineage_unique');
            $table->unique(['id', 'curriculum_version_id'], 'curriculum_topics_version_scope_unique');
            $table->index(['curriculum_version_id', 'page_start', 'page_end'], 'curriculum_topics_pages_index');
        });

        DB::statement('alter table `curriculum_topics` add constraint `curriculum_topics_position_check` check (`position` between 1 and 200)');
        DB::statement('alter table `curriculum_topics` add constraint `curriculum_topics_pages_check` check (((`page_start` is null) = (`page_end` is null)) and (`page_start` is null or (`page_start` between 1 and 999 and `page_end` between `page_start` and 999)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_topics');
    }
};

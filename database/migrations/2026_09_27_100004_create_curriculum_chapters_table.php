<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T04): a chapter (or unit, or lesson) of a curriculum version. The
 * lineage survives into later versions; number uniqueness inside a draft is
 * checked by the document validator under the version lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_chapters', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('curriculum_version_id')->constrained('curriculum_versions')->restrictOnDelete();
            $table->ulid('lineage_id');
            $table->unsignedTinyInteger('number');
            $table->unsignedSmallInteger('page_start')->nullable();
            $table->unsignedSmallInteger('page_end')->nullable();
            $table->timestamps();

            $table->unique(['curriculum_version_id', 'lineage_id'], 'curriculum_chapters_lineage_unique');
            $table->unique(['id', 'curriculum_version_id'], 'curriculum_chapters_version_scope_unique');
            $table->index(['curriculum_version_id', 'number'], 'curriculum_chapters_number_index');
        });

        DB::statement('alter table `curriculum_chapters` add constraint `curriculum_chapters_number_check` check (`number` between 1 and 99)');
        DB::statement('alter table `curriculum_chapters` add constraint `curriculum_chapters_pages_check` check (((`page_start` is null) = (`page_end` is null)) and (`page_start` is null or (`page_start` between 1 and 999 and `page_end` between `page_start` and 999)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_chapters');
    }
};

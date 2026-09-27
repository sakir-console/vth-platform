<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T03): the textbook title of a curriculum version per locale.
 * Written only by Actions through the query builder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_version_translations', function (Blueprint $table) {
            $table->foreignUlid('curriculum_version_id')->constrained('curriculum_versions')->restrictOnDelete();
            $table->string('locale', 8);
            $table->string('textbook_title', 150);
            $table->timestamps();

            $table->primary(['curriculum_version_id', 'locale']);
        });

        DB::statement("alter table `curriculum_version_translations` add constraint `curriculum_version_translations_locale_check` check (`locale` in ('bn', 'en'))");
        DB::statement('alter table `curriculum_version_translations` add constraint `curriculum_version_translations_title_check` check (char_length(`textbook_title`) between 1 and 150)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_version_translations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T07): a topic title per locale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_topic_translations', function (Blueprint $table) {
            $table->foreignUlid('curriculum_topic_id')->constrained('curriculum_topics')->restrictOnDelete();
            $table->string('locale', 8);
            $table->string('title', 150);
            $table->timestamps();

            $table->primary(['curriculum_topic_id', 'locale']);
        });

        DB::statement("alter table `curriculum_topic_translations` add constraint `curriculum_topic_translations_locale_check` check (`locale` in ('bn', 'en'))");
        DB::statement('alter table `curriculum_topic_translations` add constraint `curriculum_topic_translations_title_check` check (char_length(`title`) between 1 and 150)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_topic_translations');
    }
};

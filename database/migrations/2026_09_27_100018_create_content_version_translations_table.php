<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T18): the title and summary of a lesson version per locale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_version_translations', function (Blueprint $table) {
            $table->foreignUlid('content_version_id')->constrained('content_versions')->restrictOnDelete();
            $table->string('locale', 8);
            $table->string('title', 150);
            $table->string('summary', 300)->nullable();
            $table->timestamps();

            $table->primary(['content_version_id', 'locale']);
        });

        DB::statement("alter table `content_version_translations` add constraint `content_version_translations_locale_check` check (`locale` in ('bn', 'en'))");
        DB::statement('alter table `content_version_translations` add constraint `content_version_translations_title_check` check (char_length(`title`) between 1 and 150)');
    }

    public function down(): void
    {
        Schema::dropIfExists('content_version_translations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T9, D-187): one row per slide and language with its visual, its
 * texts and its narration. The visual is a medium of the slide's own type
 * (an image slide shows an image, a Lottie slide a Lottie) and narration is
 * audio; a transcript exists only with narration. Missing alt texts,
 * transcripts and narration are submit problems.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_slide_translations', function (Blueprint $table) {
            $table->ulid('content_slide_id');
            $table->string('slide_type', 8);
            $table->string('locale', 8);
            $table->char('visual_media_id', 26);
            $table->string('visual_media_kind', 8);
            $table->string('alt', 600)->nullable();
            $table->string('caption', 250)->nullable();
            $table->string('transcript', 3000)->nullable();
            $table->char('audio_media_id', 26)->nullable();
            $table->string('audio_media_kind', 8)->nullable();
            $table->timestamps();

            $table->primary(['content_slide_id', 'locale']);
            $table->index(['content_slide_id', 'slide_type'], 'content_slide_translations_slide_fk_index');
            $table->foreign(['content_slide_id', 'slide_type'], 'content_slide_translations_slide_fk')
                ->references(['id', 'type'])->on('content_slides')->restrictOnDelete();
            $table->index(['visual_media_id', 'visual_media_kind'], 'content_slide_translations_visual_fk_index');
            $table->foreign(['visual_media_id', 'visual_media_kind'], 'content_slide_translations_visual_fk')
                ->references(['id', 'kind'])->on('media_assets')->restrictOnDelete();
            $table->index(['audio_media_id', 'audio_media_kind'], 'content_slide_translations_audio_fk_index');
            $table->foreign(['audio_media_id', 'audio_media_kind'], 'content_slide_translations_audio_fk')
                ->references(['id', 'kind'])->on('media_assets')->restrictOnDelete();
        });

        $checks = [
            'locale' => "`locale` in ('bn', 'en')",
            'visual' => '`visual_media_kind` = `slide_type`',
            'audio' => "((`audio_media_id` is null) = (`audio_media_kind` is null)) and (`audio_media_kind` is null or `audio_media_kind` = 'audio')",
            'alt' => '`alt` is null or char_length(`alt`) between 1 and 600',
            'caption' => '`caption` is null or char_length(`caption`) between 1 and 250',
            'transcript' => '`transcript` is null or char_length(`transcript`) between 1 and 3000',
            'transcript_audio' => '`transcript` is null or `audio_media_id` is not null',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_slide_translations` add constraint `content_slide_translations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_slide_translations');
    }
};

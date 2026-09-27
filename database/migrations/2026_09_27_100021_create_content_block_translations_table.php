<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T21): the per-locale body of a block. The block type is copied
 * into the key so the audio slot exists only on audio blocks and accepts
 * only audio media. An audio body stores {transcript} only; the media id
 * lives in its column alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_block_translations', function (Blueprint $table) {
            $table->ulid('content_block_id');
            $table->string('block_type', 16);
            $table->string('locale', 8);
            $table->json('body');
            $table->char('audio_media_id', 26)->nullable();
            $table->string('audio_media_kind', 8)->nullable();
            $table->timestamps();

            $table->primary(['content_block_id', 'locale']);
            $table->index(['content_block_id', 'block_type'], 'content_block_translations_block_fk_index');
            $table->foreign(['content_block_id', 'block_type'], 'content_block_translations_block_fk')
                ->references(['id', 'type'])->on('content_blocks')->restrictOnDelete();
            $table->index(['audio_media_id', 'audio_media_kind'], 'content_block_translations_audio_fk_index');
            $table->foreign(['audio_media_id', 'audio_media_kind'], 'content_block_translations_audio_fk')
                ->references(['id', 'kind'])->on('media_assets')->restrictOnDelete();
        });

        DB::statement("alter table `content_block_translations` add constraint `content_block_translations_locale_check` check (`locale` in ('bn', 'en'))");
        DB::statement("alter table `content_block_translations` add constraint `content_block_translations_body_check` check (json_type(`body`) = 'OBJECT')");
        DB::statement("alter table `content_block_translations` add constraint `content_block_translations_audio_check` check (((`block_type` = 'audio') = (`audio_media_id` is not null)) and ((`audio_media_id` is null) = (`audio_media_kind` is null)) and (`audio_media_kind` is null or `audio_media_kind` = 'audio'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('content_block_translations');
    }
};

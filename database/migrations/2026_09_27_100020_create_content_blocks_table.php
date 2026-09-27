<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T20): a structured block of a lesson version in one of the five
 * explanation variants. Settings are shared across locales; the image slot
 * accepts only image media. (id, type) is the parent key that keeps each
 * translation's block type equal to the block's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_blocks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('content_version_id')->constrained('content_versions')->restrictOnDelete();
            $table->ulid('lineage_id');
            $table->string('variant', 16);
            $table->unsignedSmallInteger('position');
            $table->string('type', 16);
            $table->json('settings');
            $table->char('image_media_id', 26)->nullable();
            $table->string('image_media_kind', 8)->nullable();
            $table->timestamps();

            $table->index(['image_media_id', 'image_media_kind'], 'content_blocks_image_fk_index');
            $table->foreign(['image_media_id', 'image_media_kind'], 'content_blocks_image_fk')
                ->references(['id', 'kind'])->on('media_assets')->restrictOnDelete();
            $table->unique(['content_version_id', 'lineage_id'], 'content_blocks_lineage_unique');
            $table->unique(['id', 'type'], 'content_blocks_type_scope_unique');
            $table->index(['content_version_id', 'variant', 'position'], 'content_blocks_order_index');
        });

        $checks = [
            'variant' => "`variant` in ('primary', 'simpler_words', 'drawing', 'real_life', 'small_steps')",
            'type' => "`type` in ('heading', 'paragraph', 'steps', 'example', 'image', 'audio', 'callout')",
            'position' => '`position` between 1 and 40',
            'settings' => "json_type(`settings`) = 'OBJECT'",
            'image' => "((`type` = 'image') = (`image_media_id` is not null)) and ((`image_media_id` is null) = (`image_media_kind` is null)) and (`image_media_kind` is null or `image_media_kind` = 'image')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_blocks` add constraint `content_blocks_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_blocks');
    }
};

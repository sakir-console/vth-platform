<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T8, D-185): a pre-made slide of one explanation variant of a
 * content version, a picture or a Lottie animation. Draft rows are
 * rewritten by the save; published rows are immutable. (id, type) is the
 * parent key that keeps every language row's visual of the slide's type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_slides', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_version_id');
            $table->ulid('lineage_id');
            $table->string('variant', 16);
            $table->unsignedSmallInteger('position');
            $table->string('type', 8);
            $table->unsignedTinyInteger('hold_seconds')->nullable();
            $table->boolean('loop_animation')->default(false);
            $table->string('still_frame', 8)->nullable();
            $table->timestamps();

            $table->unique(['content_version_id', 'lineage_id'], 'content_slides_lineage_unique');
            $table->unique(['id', 'type'], 'content_slides_type_scope_unique');
            $table->index(['content_version_id', 'variant', 'position'], 'content_slides_order_index');
            $table->foreign('content_version_id', 'content_slides_version_fk')
                ->references('id')->on('content_versions')->restrictOnDelete();
        });

        $checks = [
            'variant' => "`variant` in ('primary', 'simpler_words', 'drawing', 'real_life', 'small_steps')",
            'type' => "`type` in ('image', 'lottie')",
            'position' => '`position` between 1 and 40',
            'hold' => '`hold_seconds` is null or `hold_seconds` between 3 and 120',
            'loop' => "`type` = 'lottie' or `loop_animation` = false",
            'still' => "((`type` = 'lottie') = (`still_frame` is not null)) and (`still_frame` is null or `still_frame` in ('first', 'last'))",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_slides` add constraint `content_slides_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_slides');
    }
};

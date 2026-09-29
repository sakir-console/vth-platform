<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (M04): a unique (content_version_id, lineage_id, variant) key
 * on content blocks, so a learner's "I didn't understand" can prove that
 * the block it names was in the variant shown (C15). Additive: a superset
 * of content_blocks_lineage_unique; no data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_blocks', function (Blueprint $table) {
            $table->unique(['content_version_id', 'lineage_id', 'variant'], 'content_blocks_variant_scope_unique');
        });
    }

    /**
     * Fails while a Phase 4 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('content_blocks', function (Blueprint $table) {
            $table->dropUnique('content_blocks_variant_scope_unique');
        });
    }
};

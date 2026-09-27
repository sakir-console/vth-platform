<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T16): a lesson or refresher of a curriculum, anchored to a topic
 * or to concepts. (id, curriculum_id, anchor) is the parent key that keeps
 * every version on the same curriculum and anchor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('curriculum_id')->constrained('curricula')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('anchor', 8);
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['id', 'curriculum_id', 'anchor'], 'contents_scope_unique');
            $table->index(['curriculum_id', 'kind'], 'contents_curriculum_index');
        });

        DB::statement("alter table `contents` add constraint `contents_kind_check` check (`kind` in ('lesson', 'refresher'))");
        DB::statement("alter table `contents` add constraint `contents_anchor_check` check (`anchor` in ('topic', 'concept'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('contents');
    }
};

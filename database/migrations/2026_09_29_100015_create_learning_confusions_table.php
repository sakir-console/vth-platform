<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L6): append-only "I didn't understand" taps (trigger_kind
 * learner, with the tap's request key) and automatic re-explanations after
 * a failed round (trigger_kind check_round). A named block was in the
 * variant shown of the run's pinned version (C15). Confusions never change
 * mastery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_confusions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('learning_run_id');
            $table->ulid('student_user_id');
            $table->ulid('content_version_id');
            $table->string('trigger_kind', 12);
            $table->string('from_variant', 16);
            $table->string('to_variant', 16);
            $table->char('block_lineage_id', 26)->nullable();
            $table->char('request_key', 36)->nullable();
            $table->timestamp('occurred_at', 6);

            $table->unique(['learning_run_id', 'request_key'], 'learning_confusions_key_unique');
            $table->index(['student_user_id', 'occurred_at'], 'learning_confusions_student_index');

            $table->index(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_confusions_run_fk_index');
            $table->foreign(['learning_run_id', 'student_user_id', 'content_version_id'], 'learning_confusions_run_fk')
                ->references(['id', 'student_user_id', 'content_version_id'])->on('learning_runs')->restrictOnDelete();

            $table->index(['content_version_id', 'block_lineage_id', 'from_variant'], 'learning_confusions_block_fk_index');
            $table->foreign(['content_version_id', 'block_lineage_id', 'from_variant'], 'learning_confusions_block_fk')
                ->references(['content_version_id', 'lineage_id', 'variant'])->on('content_blocks')->restrictOnDelete();
        });

        $variants = "'primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'";
        $checks = [
            'trigger_kind' => "`trigger_kind` in ('learner', 'check_round')",
            'variants' => "`from_variant` in ({$variants}) and `to_variant` in ({$variants})",
            'key' => "(`trigger_kind` = 'learner') = (`request_key` is not null)",
            'block' => "`block_lineage_id` is null or `trigger_kind` = 'learner'",
            'uuid' => "`request_key` is null or regexp_like(`request_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_confusions` add constraint `learning_confusions_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_confusions');
    }
};

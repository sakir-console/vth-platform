<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T1): a check question of a content version, one of five
 * mini-game types. Draft rows are rewritten by the document save and
 * published rows are immutable. (id, type) is the parent key that allows
 * options only on choice and blank questions and items only on match and
 * order questions; (id, content_version_id, type, lineage_id) lets a drawn
 * learner question prove its version, type and lineage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_questions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_version_id');
            $table->ulid('lineage_id');
            $table->unsignedTinyInteger('position');
            $table->string('type', 8);
            $table->integer('number_answer')->nullable();
            $table->timestamps();

            $table->unique(['content_version_id', 'lineage_id'], 'content_check_questions_lineage_unique');
            $table->unique(['id', 'content_version_id'], 'content_check_questions_version_scope_unique');
            $table->unique(['id', 'type'], 'content_check_questions_type_scope_unique');
            $table->unique(['id', 'content_version_id', 'type', 'lineage_id'], 'content_check_questions_draw_scope_unique');
            $table->index(['content_version_id', 'position'], 'content_check_questions_order_index');
            $table->foreign('content_version_id', 'content_check_questions_version_fk')
                ->references('id')->on('content_versions')->restrictOnDelete();
        });

        $checks = [
            'type' => "`type` in ('choice', 'number', 'match', 'order', 'blank')",
            'position' => '`position` between 1 and 20',
            'number' => "`number_answer` is null or `type` = 'number'",
            'number_range' => '`number_answer` is null or `number_answer` between -99999 and 99999',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_check_questions` add constraint `content_check_questions_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_questions');
    }
};

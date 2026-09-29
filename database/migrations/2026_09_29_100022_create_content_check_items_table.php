<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T6, D-191): the pairs of a match question and the items of an
 * order question. position is the correct order of an order question and
 * the left-hand order of a match question, whose pair is the row itself.
 * The question type is copied into the key, so items exist on no other
 * type. Draft rows are rewritten by the save; published rows are immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_check_question_id');
            $table->string('question_type', 8);
            $table->ulid('lineage_id');
            $table->unsignedTinyInteger('position');
            $table->timestamps();

            $table->unique(['content_check_question_id', 'lineage_id'], 'content_check_items_lineage_unique');
            $table->index(['content_check_question_id', 'question_type'], 'content_check_items_question_fk_index');
            $table->foreign(['content_check_question_id', 'question_type'], 'content_check_items_question_fk')
                ->references(['id', 'type'])->on('content_check_questions')->restrictOnDelete();
            $table->index(['content_check_question_id', 'position'], 'content_check_items_order_index');
        });

        DB::statement("alter table `content_check_items` add constraint `content_check_items_type_check` check (`question_type` in ('match', 'order'))");
        DB::statement('alter table `content_check_items` add constraint `content_check_items_position_check` check (`position` between 1 and 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_items');
    }
};

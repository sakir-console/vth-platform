<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T7): an item's texts in one locale: the left text of a pair or
 * an order item, the right text of a pair, and a pair's optional reason,
 * shown only in the end-of-run review (D-191). That match_text and feedback
 * belong to match items only is a save rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_item_translations', function (Blueprint $table) {
            $table->ulid('content_check_item_id');
            $table->string('locale', 8);
            $table->string('text', 80)->nullable();
            $table->string('match_text', 80)->nullable();
            $table->string('feedback', 200)->nullable();
            $table->timestamps();

            $table->primary(['content_check_item_id', 'locale']);
            $table->foreign('content_check_item_id', 'content_check_item_translations_item_fk')
                ->references('id')->on('content_check_items')->restrictOnDelete();
        });

        $checks = [
            'locale' => "`locale` in ('bn', 'en')",
            'text' => '`text` is null or char_length(`text`) between 1 and 80',
            'match_text' => '`match_text` is null or char_length(`match_text`) between 1 and 80',
            'feedback' => '`feedback` is null or char_length(`feedback`) between 1 and 200',
            'not_empty' => '`text` is not null or `match_text` is not null or `feedback` is not null',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_check_item_translations` add constraint `content_check_item_translations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_item_translations');
    }
};

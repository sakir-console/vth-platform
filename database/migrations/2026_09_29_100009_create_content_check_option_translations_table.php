<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T5): an option's text and its feedback in one locale. Wrong
 * options' feedback explains the mistake without stating the right answer
 * (D-152); completeness is a submit problem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_option_translations', function (Blueprint $table) {
            $table->ulid('content_check_option_id');
            $table->string('locale', 8);
            $table->string('text', 150)->nullable();
            $table->string('feedback', 200)->nullable();
            $table->timestamps();

            $table->primary(['content_check_option_id', 'locale']);
            $table->foreign('content_check_option_id', 'content_check_option_translations_option_fk')
                ->references('id')->on('content_check_options')->restrictOnDelete();
        });

        $checks = [
            'locale' => "`locale` in ('bn', 'en')",
            'text' => '`text` is null or char_length(`text`) between 1 and 150',
            'feedback' => '`feedback` is null or char_length(`feedback`) between 1 and 200',
            'not_empty' => '`text` is not null or `feedback` is not null',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_check_option_translations` add constraint `content_check_option_translations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_option_translations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T2): the texts of a check question in one locale: the prompt,
 * the explanation shown in the end-of-run review and the hint shown after
 * a wrong number, match or order answer. Plain text; completeness is a
 * submit problem, not a database rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_check_question_translations', function (Blueprint $table) {
            $table->ulid('content_check_question_id');
            $table->string('locale', 8);
            $table->string('prompt', 300)->nullable();
            $table->string('explanation', 500)->nullable();
            $table->string('hint', 200)->nullable();
            $table->timestamps();

            $table->primary(['content_check_question_id', 'locale']);
            $table->foreign('content_check_question_id', 'content_check_question_translations_question_fk')
                ->references('id')->on('content_check_questions')->restrictOnDelete();
        });

        $checks = [
            'locale' => "`locale` in ('bn', 'en')",
            'prompt' => '`prompt` is null or char_length(`prompt`) between 1 and 300',
            'explanation' => '`explanation` is null or char_length(`explanation`) between 1 and 500',
            'hint' => '`hint` is null or char_length(`hint`) between 1 and 200',
            'not_empty' => '`prompt` is not null or `explanation` is not null or `hint` is not null',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_check_question_translations` add constraint `content_check_question_translations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_check_question_translations');
    }
};

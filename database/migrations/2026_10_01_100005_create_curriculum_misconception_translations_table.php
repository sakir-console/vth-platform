<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (C3, D-201, D-228): the reviewed texts of a catalogued
 * misconception per locale: `title` (staff and teachers), `learner_title`
 * (children and guardians, worded as a skill to practise), `teacher_tip`
 * and `guardian_tip`. Required texts are submit problems, not CHECKs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_misconception_translations', function (Blueprint $table) {
            $table->ulid('curriculum_version_misconception_id');
            $table->string('locale', 8);
            $table->string('title', 120)->nullable();
            $table->string('learner_title', 80)->nullable();
            $table->string('teacher_tip', 400)->nullable();
            $table->string('guardian_tip', 240)->nullable();
            $table->timestamps();

            $table->primary(['curriculum_version_misconception_id', 'locale']);
            $table->foreign('curriculum_version_misconception_id', 'curriculum_misconception_translations_fk')
                ->references('id')->on('curriculum_version_misconceptions')->restrictOnDelete();
        });

        $checks = [
            'locale' => "`locale` in ('bn', 'en')",
            'title' => '`title` is null or char_length(`title`) between 1 and 120',
            'learner_title' => '`learner_title` is null or char_length(`learner_title`) between 1 and 80',
            'teacher_tip' => '`teacher_tip` is null or char_length(`teacher_tip`) between 1 and 400',
            'guardian_tip' => '`guardian_tip` is null or char_length(`guardian_tip`) between 1 and 240',
            'not_empty' => '`title` is not null or `learner_title` is not null or `teacher_tip` is not null or `guardian_tip` is not null',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `curriculum_misconception_translations` add constraint `curriculum_misconception_translations_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_misconception_translations');
    }
};

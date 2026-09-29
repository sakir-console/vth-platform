<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L8): the mastery projection per student and concept, a pure fold
 * of learning_concept_evidence (D-162). A row is inserted after its first
 * evidence row in the same transaction and updated by primary key; it
 * always points at a real evidence row of the same student and concept.
 * Mastery belongs to the child and has no institute: staff and guardian
 * views fold evidence instead (D-165).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_concept_mastery', function (Blueprint $table) {
            $table->ulid('student_user_id');
            $table->ulid('learning_concept_id');
            $table->ulid('subject_id');
            $table->string('state', 12);
            $table->unsignedTinyInteger('consecutive_failed')->default(0);
            $table->unsignedSmallInteger('rounds_passed')->default(0);
            $table->unsignedSmallInteger('rounds_failed')->default(0);
            $table->date('provisional_on')->nullable();
            $table->date('mastered_on')->nullable();
            $table->date('review_due_on')->nullable();
            $table->ulid('last_evidence_id');
            $table->timestamp('last_evidence_at', 6);
            $table->timestamps(6);

            $table->primary(['student_user_id', 'learning_concept_id']);
            $table->index(['student_user_id', 'subject_id', 'state'], 'learning_concept_mastery_subject_index');
            $table->index(['student_user_id', 'review_due_on'], 'learning_concept_mastery_review_index');

            $table->foreign('student_user_id', 'learning_concept_mastery_profile_fk')
                ->references('student_user_id')->on('learning_profiles')->restrictOnDelete();

            $table->index(['learning_concept_id', 'subject_id'], 'learning_concept_mastery_concept_fk_index');
            $table->foreign(['learning_concept_id', 'subject_id'], 'learning_concept_mastery_concept_fk')
                ->references(['id', 'subject_id'])->on('learning_concepts')->restrictOnDelete();

            $table->index(['last_evidence_id', 'student_user_id', 'learning_concept_id'], 'learning_concept_mastery_evidence_fk_index');
            $table->foreign(['last_evidence_id', 'student_user_id', 'learning_concept_id'], 'learning_concept_mastery_evidence_fk')
                ->references(['id', 'student_user_id', 'learning_concept_id'])->on('learning_concept_evidence')->restrictOnDelete();
        });

        $checks = [
            'state' => "`state` in ('learning', 'provisional', 'mastered', 'struggling')",
            'provisional' => "(`state` = 'provisional') = (`provisional_on` is not null)",
            'mastered' => "(`state` = 'mastered') = (`mastered_on` is not null)",
            'review' => "(`state` = 'mastered') = (`review_due_on` is null)",
            'consecutive' => "(`state` <> 'struggling' or `consecutive_failed` >= 1) and (`state` <> 'mastered' or `consecutive_failed` = 0) and `consecutive_failed` <= 99",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `learning_concept_mastery` add constraint `learning_concept_mastery_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_concept_mastery');
    }
};

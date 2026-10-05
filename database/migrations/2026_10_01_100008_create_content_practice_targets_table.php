<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (T11, D-203): the one target misconception of a `practice`
 * content version. The keys prove that only a practice content has a
 * target, that the target is declared in the version's pinned curriculum
 * version under the stored concept, and that the practice version itself
 * declares that concept. (content_version_id, learning_misconception_id) is
 * the parent key of practice runs. Every version of one content keeps the
 * same target (an Action guarantee).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_practice_targets', function (Blueprint $table) {
            $table->ulid('content_version_id')->primary();
            $table->ulid('content_id');
            $table->string('content_kind', 16);
            $table->ulid('curriculum_version_id');
            $table->ulid('learning_misconception_id');
            $table->ulid('learning_concept_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['content_version_id', 'learning_misconception_id'], 'content_practice_targets_run_scope_unique');
            $table->index(['learning_misconception_id', 'content_version_id'], 'content_practice_targets_lookup_index');

            $table->index(['content_version_id', 'content_id'], 'content_practice_targets_version_fk_index');
            $table->foreign(['content_version_id', 'content_id'], 'content_practice_targets_version_fk')
                ->references(['id', 'content_id'])->on('content_versions')->restrictOnDelete();
            $table->index(['content_id', 'content_kind'], 'content_practice_targets_kind_fk_index');
            $table->foreign(['content_id', 'content_kind'], 'content_practice_targets_kind_fk')
                ->references(['id', 'kind'])->on('contents')->restrictOnDelete();
            $table->index(['content_version_id', 'curriculum_version_id'], 'content_practice_targets_pin_fk_index');
            $table->foreign(['content_version_id', 'curriculum_version_id'], 'content_practice_targets_pin_fk')
                ->references(['id', 'curriculum_version_id'])->on('content_versions')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'], 'content_practice_targets_misconception_fk_index');
            $table->foreign(['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'], 'content_practice_targets_misconception_fk')
                ->references(['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'])->on('curriculum_version_misconceptions')->restrictOnDelete();
            $table->index(['content_version_id', 'learning_concept_id'], 'content_practice_targets_concept_fk_index');
            $table->foreign(['content_version_id', 'learning_concept_id'], 'content_practice_targets_concept_fk')
                ->references(['content_version_id', 'learning_concept_id'])->on('content_version_concepts')->restrictOnDelete();
        });

        DB::statement("alter table `content_practice_targets` add constraint `content_practice_targets_kind_check` check (`content_kind` = 'practice')");
    }

    public function down(): void
    {
        Schema::dropIfExists('content_practice_targets');
    }
};

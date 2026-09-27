<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T17): a version of a lesson, pinned to a published curriculum
 * version. The composite keys keep its curriculum and anchor equal to its
 * content's, and its topic, exercise and pin inside that curriculum
 * version. The generated columns allow one open and one published version
 * per content. The self-reference to the copied version is added after the
 * table exists, because its parent key is this table's own unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('content_id');
            $table->ulid('curriculum_id');
            $table->string('anchor', 8);
            $table->ulid('curriculum_version_id');
            $table->ulid('curriculum_topic_id')->nullable();
            $table->ulid('curriculum_exercise_id')->nullable();
            $table->unsignedSmallInteger('version_number');
            $table->string('status', 16);
            $table->unsignedSmallInteger('page_start')->nullable();
            $table->unsignedSmallInteger('page_end')->nullable();
            $table->unsignedTinyInteger('estimated_minutes')->nullable();
            $table->foreignUlid('author_user_id')->constrained('users')->restrictOnDelete();
            $table->ulid('source_version_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->char('document_sha256', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUlid('published_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUlid('withdrawn_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('discarded_at')->nullable();
            $table->foreignUlid('discarded_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('open_content_id', 26)->nullable()->storedAs("(case when `status` in ('draft', 'in_review') then `content_id` end)");
            $table->char('published_content_id', 26)->nullable()->storedAs("(case when `status` = 'published' then `content_id` end)");
            $table->timestamps();

            $table->index(['content_id', 'curriculum_id', 'anchor'], 'content_versions_content_fk_index');
            $table->foreign(['content_id', 'curriculum_id', 'anchor'], 'content_versions_content_fk')
                ->references(['id', 'curriculum_id', 'anchor'])->on('contents')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'curriculum_id'], 'content_versions_curriculum_version_fk_index');
            $table->foreign(['curriculum_version_id', 'curriculum_id'], 'content_versions_curriculum_version_fk')
                ->references(['id', 'curriculum_id'])->on('curriculum_versions')->restrictOnDelete();
            $table->index(['curriculum_topic_id', 'curriculum_version_id'], 'content_versions_topic_fk_index');
            $table->foreign(['curriculum_topic_id', 'curriculum_version_id'], 'content_versions_topic_fk')
                ->references(['id', 'curriculum_version_id'])->on('curriculum_topics')->restrictOnDelete();
            $table->index(['curriculum_exercise_id', 'curriculum_topic_id'], 'content_versions_exercise_fk_index');
            $table->foreign(['curriculum_exercise_id', 'curriculum_topic_id'], 'content_versions_exercise_fk')
                ->references(['id', 'curriculum_topic_id'])->on('curriculum_exercises')->restrictOnDelete();
            $table->index(['source_version_id', 'content_id'], 'content_versions_source_fk_index');
            $table->unique(['content_id', 'version_number'], 'content_versions_number_unique');
            $table->unique('open_content_id', 'content_versions_open_unique');
            $table->unique('published_content_id', 'content_versions_published_unique');
            $table->unique(['id', 'content_id'], 'content_versions_content_scope_unique');
            $table->unique(['id', 'curriculum_version_id'], 'content_versions_curriculum_scope_unique');
            $table->unique(['id', 'author_user_id'], 'content_versions_author_scope_unique');
            $table->index(['status', 'submitted_at'], 'content_versions_queue_index');
        });

        Schema::table('content_versions', function (Blueprint $table) {
            $table->foreign(['source_version_id', 'content_id'], 'content_versions_source_fk')
                ->references(['id', 'content_id'])->on('content_versions')->restrictOnDelete();
        });

        $checks = [
            'status' => "`status` in ('draft', 'in_review', 'published', 'superseded', 'withdrawn', 'discarded')",
            'anchor' => "(`anchor` = 'topic') = (`curriculum_topic_id` is not null)",
            'exercise' => '`curriculum_exercise_id` is null or `curriculum_topic_id` is not null',
            'pages' => '((`page_start` is null) = (`page_end` is null)) and (`page_start` is null or (`page_start` between 1 and 999 and `page_end` between `page_start` and 999))',
            'minutes' => '`estimated_minutes` is null or `estimated_minutes` between 1 and 30',
            'numbers' => '`version_number` >= 1 and `version` >= 1',
            'review' => "(`status` not in ('in_review', 'published', 'superseded', 'withdrawn') or (`submitted_at` is not null and `document_sha256` is not null)) and (`status` <> 'draft' or (`submitted_at` is null and `document_sha256` is null))",
            'published' => "(`status` in ('published', 'superseded', 'withdrawn')) = (`published_at` is not null and `published_by_user_id` is not null)",
            'superseded' => "(`status` = 'superseded') = (`superseded_at` is not null)",
            'withdrawn' => "(`status` = 'withdrawn') = (`withdrawn_at` is not null and `withdrawn_by_user_id` is not null)",
            'discarded' => "(`status` = 'discarded') = (`discarded_at` is not null and `discarded_by_user_id` is not null)",
            'four_eyes' => '`published_by_user_id` is null or `published_by_user_id` <> `author_user_id`',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `content_versions` add constraint `content_versions_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::table('content_versions', function (Blueprint $table) {
            $table->dropForeign('content_versions_source_fk');
        });

        Schema::dropIfExists('content_versions');
    }
};

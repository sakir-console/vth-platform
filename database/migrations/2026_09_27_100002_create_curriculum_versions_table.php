<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T02): a textbook edition of a curriculum. draft → in_review →
 * published → superseded; drafts and versions in review may be discarded.
 * The generated columns allow one open (draft or in review) and one current
 * (published) version per curriculum. Four-eyes and status coherence are
 * enforced here. The self-reference to the copied version is added after
 * the table exists, because its parent key is this table's own unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_id');
            $table->ulid('subject_id');
            $table->unsignedSmallInteger('version_number');
            $table->string('status', 16);
            $table->string('textbook_edition', 40);
            $table->string('section_term', 16);
            $table->unsignedSmallInteger('page_count')->nullable();
            $table->foreignUlid('author_user_id')->constrained('users')->restrictOnDelete();
            $table->ulid('source_version_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->char('document_sha256', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUlid('published_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->foreignUlid('discarded_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('open_curriculum_id', 26)->nullable()->storedAs("(case when `status` in ('draft', 'in_review') then `curriculum_id` end)");
            $table->char('current_curriculum_id', 26)->nullable()->storedAs("(case when `status` = 'published' then `curriculum_id` end)");
            $table->timestamps();

            $table->index(['curriculum_id', 'subject_id'], 'curriculum_versions_curriculum_fk_index');
            $table->foreign(['curriculum_id', 'subject_id'], 'curriculum_versions_curriculum_fk')
                ->references(['id', 'subject_id'])->on('curricula')->restrictOnDelete();
            $table->unique(['curriculum_id', 'version_number'], 'curriculum_versions_number_unique');
            $table->unique('open_curriculum_id', 'curriculum_versions_open_unique');
            $table->unique('current_curriculum_id', 'curriculum_versions_current_unique');
            $table->unique(['id', 'curriculum_id'], 'curriculum_versions_curriculum_scope_unique');
            $table->unique(['id', 'subject_id'], 'curriculum_versions_subject_scope_unique');
            $table->unique(['id', 'author_user_id'], 'curriculum_versions_author_scope_unique');
            $table->index(['status', 'submitted_at'], 'curriculum_versions_queue_index');
            $table->index(['source_version_id', 'curriculum_id'], 'curriculum_versions_source_fk_index');
        });

        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->foreign(['source_version_id', 'curriculum_id'], 'curriculum_versions_source_fk')
                ->references(['id', 'curriculum_id'])->on('curriculum_versions')->restrictOnDelete();
        });

        $checks = [
            'status' => "`status` in ('draft', 'in_review', 'published', 'superseded', 'discarded')",
            'term' => "`section_term` in ('chapter', 'unit', 'lesson')",
            'edition' => 'char_length(`textbook_edition`) between 1 and 40',
            'page_count' => '`page_count` is null or `page_count` between 1 and 999',
            'numbers' => '`version_number` >= 1 and `version` >= 1',
            'review' => "(`status` not in ('in_review', 'published', 'superseded') or (`submitted_at` is not null and `document_sha256` is not null)) and (`status` <> 'draft' or (`submitted_at` is null and `document_sha256` is null))",
            'published' => "(`status` in ('published', 'superseded')) = (`published_at` is not null and `published_by_user_id` is not null)",
            'superseded' => "(`status` = 'superseded') = (`superseded_at` is not null)",
            'discarded' => "(`status` = 'discarded') = (`discarded_at` is not null and `discarded_by_user_id` is not null)",
            'four_eyes' => '`published_by_user_id` is null or `published_by_user_id` <> `author_user_id`',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `curriculum_versions` add constraint `curriculum_versions_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->dropForeign('curriculum_versions_source_fk');
        });

        Schema::dropIfExists('curriculum_versions');
    }
};

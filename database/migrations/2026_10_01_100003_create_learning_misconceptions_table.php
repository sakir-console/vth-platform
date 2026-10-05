<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (C1, D-201): the per-subject misconception registry, the
 * learning_concepts pattern. Identity only: an immutable key, with no
 * texts, status or lifecycle (texts are version-scoped). Inserted only by
 * the curriculum document save (INSERT IGNORE, then a locking re-select);
 * rows are never updated or deleted, and observations key on the id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_misconceptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('subject_id');
            $table->string('key', 64)->collation('utf8mb4_bin');
            $table->ulid('created_by_user_id');
            $table->timestamps();

            $table->unique(['subject_id', 'key'], 'learning_misconceptions_key_unique');
            $table->unique(['id', 'subject_id'], 'learning_misconceptions_subject_scope_unique');
            $table->foreign('subject_id', 'learning_misconceptions_subject_fk')
                ->references('id')->on('subjects')->restrictOnDelete();
            $table->index('created_by_user_id', 'learning_misconceptions_created_by_fk_index');
            $table->foreign('created_by_user_id', 'learning_misconceptions_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        DB::statement("alter table `learning_misconceptions` add constraint `learning_misconceptions_key_check` check (regexp_like(`key`, '^[a-z][a-z0-9_]{2,63}$', 'c'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_misconceptions');
    }
};

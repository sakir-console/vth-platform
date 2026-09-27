<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T09): the per-subject concept registry. Identity only: an
 * immutable key, with no names, status or lifecycle (names and roles are
 * version-scoped). Rows are never updated or deleted; Phase 4 mastery keys
 * on the id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_concepts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('key', 64)->collation('utf8mb4_bin');
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['subject_id', 'key'], 'learning_concepts_key_unique');
            $table->unique(['id', 'subject_id'], 'learning_concepts_subject_scope_unique');
        });

        DB::statement("alter table `learning_concepts` add constraint `learning_concepts_key_check` check (regexp_like(`key`, '^[a-z][a-z0-9_]{2,63}$', 'c'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_concepts');
    }
};

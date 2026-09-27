<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T01): one curriculum per catalog offering (level × subject). The
 * composite key ties it to the offering; (id, subject_id) is the parent key
 * that versions use to carry the subject down to their concepts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_level_id');
            $table->ulid('subject_id');
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['academic_level_id', 'subject_id'], 'curricula_offering_unique');
            $table->unique(['id', 'subject_id'], 'curricula_subject_scope_unique');
            $table->foreign(['academic_level_id', 'subject_id'], 'curricula_offering_fk')
                ->references(['academic_level_id', 'subject_id'])->on('academic_level_subjects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curricula');
    }
};

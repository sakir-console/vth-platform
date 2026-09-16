<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: which catalog subjects a level offers. The unique pair is the
 * parent key that institute class subjects must match.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_level_subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_level_id')->constrained('academic_levels')->restrictOnDelete();
            $table->foreignUlid('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_compulsory');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['academic_level_id', 'subject_id'], 'academic_level_subjects_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_level_subjects');
    }
};

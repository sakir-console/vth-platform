<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (M02): a unique (id, session_class_id, academic_session_id,
 * institute_id, academic_level_id, subject_id) key on class subjects, so
 * learning runs and walks can prove a class subject of the enrollment's
 * class with its level and subject (D-168). Additive: a superset of the
 * primary key; no data changes. Takes a metadata lock: run it while the
 * application is quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_subjects', function (Blueprint $table) {
            $table->unique(['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'], 'class_subjects_learning_scope_unique');
        });
    }

    /**
     * Fails while a Phase 4 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('class_subjects', function (Blueprint $table) {
            $table->dropUnique('class_subjects_learning_scope_unique');
        });
    }
};

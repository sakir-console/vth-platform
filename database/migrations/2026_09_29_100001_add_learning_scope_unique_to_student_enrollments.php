<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (M01): a unique (id, student_user_id, institute_id,
 * academic_session_id, session_class_id) key on enrollments, so learning
 * runs and walks can prove the student's own enrollment at that institute,
 * session and class by a composite foreign key (D-168). Additive: `id` is
 * already the primary key, so every existing row satisfies it; no data
 * changes. Takes a metadata lock: run it while the application is quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->unique(['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'], 'student_enrollments_learning_scope_unique');
        });
    }

    /**
     * Fails while a Phase 4 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropUnique('student_enrollments_learning_scope_unique');
        });
    }
};

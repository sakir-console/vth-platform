<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (M01): a unique (id, student_user_id, institute_id,
 * class_section_id) key on enrollments, so an in-app attempt and a paper
 * sheet can prove by a composite foreign key that the child's enrolment
 * was in the assessment's section (D-222). Additive: `id` is already the
 * primary key, so every existing row satisfies it; no data changes. The
 * table holds real Phase 2 data: the statement takes a metadata lock, so
 * run it while the application is quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->unique(['id', 'student_user_id', 'institute_id', 'class_section_id'], 'student_enrollments_section_scope_unique');
        });
    }

    /**
     * Fails while a Phase 5 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropUnique('student_enrollments_section_scope_unique');
        });
    }
};

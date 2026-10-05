<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (M02): a unique (id, class_section_id, class_subject_id,
 * membership_id, instructor_user_id) key on instructor assignments, so an
 * assessment can prove by a composite foreign key that its creator held an
 * assignment for exactly its section and class subject (D-207, D-222).
 * Additive: `id` is already the primary key, so every existing row
 * satisfies it; no data changes. The table holds real Phase 2 data: the
 * statement takes a metadata lock, so run it while the application is
 * quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instructor_assignments', function (Blueprint $table) {
            $table->unique(['id', 'class_section_id', 'class_subject_id', 'membership_id', 'instructor_user_id'], 'instructor_assignments_assessment_scope_unique');
        });
    }

    /**
     * Fails while a Phase 5 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('instructor_assignments', function (Blueprint $table) {
            $table->dropUnique('instructor_assignments_assessment_scope_unique');
        });
    }
};

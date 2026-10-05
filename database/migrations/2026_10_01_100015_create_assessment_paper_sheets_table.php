<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A5, D-209): one child's paper sheet, entered by a teacher on a
 * phone. Staff-entered data: never a learner row (D-210). The keys prove
 * that the sheet belongs to a paper assessment of that institute, section,
 * class subject and subject, that the child's enrolment was in that
 * section, and that the latest saver is a member of the institute. One
 * sheet per child and assessment; (id, assessment_id, status) is the
 * parent key that allows marks only on an `entered` sheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_paper_sheets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('assessment_id');
            $table->string('delivery', 8)->default('paper');
            $table->ulid('institute_id');
            $table->ulid('class_section_id');
            $table->ulid('class_subject_id');
            $table->ulid('subject_id');
            $table->ulid('student_enrollment_id');
            $table->ulid('student_user_id');
            $table->string('status', 8);
            $table->ulid('entered_by_membership_id');
            $table->ulid('entered_by_user_id');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['assessment_id', 'student_user_id'], 'assessment_paper_sheets_student_unique');
            $table->unique(['id', 'assessment_id', 'status'], 'assessment_paper_sheets_mark_scope_unique');

            $assessment = ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'];
            $table->index($assessment, 'assessment_paper_sheets_assessment_fk_index');
            $table->foreign($assessment, 'assessment_paper_sheets_assessment_fk')
                ->references(['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'])->on('assessments')->restrictOnDelete();

            $enrollment = ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'];
            $table->index($enrollment, 'assessment_paper_sheets_enrollment_fk_index');
            $table->foreign($enrollment, 'assessment_paper_sheets_enrollment_fk')
                ->references(['id', 'student_user_id', 'institute_id', 'class_section_id'])->on('student_enrollments')->restrictOnDelete();

            $enterer = ['entered_by_membership_id', 'institute_id', 'entered_by_user_id'];
            $table->index($enterer, 'assessment_paper_sheets_enterer_fk_index');
            $table->foreign($enterer, 'assessment_paper_sheets_enterer_fk')
                ->references(['id', 'institute_id', 'user_id'])->on('institute_memberships')->restrictOnDelete();
        });

        $checks = [
            'delivery' => "`delivery` = 'paper'",
            'status' => "`status` in ('entered', 'absent')",
            'version' => '`version` >= 1',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessment_paper_sheets` add constraint `assessment_paper_sheets_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_paper_sheets');
    }
};

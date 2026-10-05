<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (A1, D-207): a class check of one section and class subject,
 * built by an assigned instructor from the question bank. The keys prove
 * that the creator held an assignment for exactly this section and class
 * subject through that membership, and that the class subject, level,
 * subject, curriculum and curriculum version belong together. Lifecycle
 * draft → published → closed, or cancelled; a cancelled assessment keeps
 * published_at and published_by_user_id when it was published (C6). The
 * phase (upcoming, open, ended) is computed on read (D-225).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->ulid('class_section_id');
            $table->ulid('class_subject_id');
            $table->ulid('academic_level_id');
            $table->ulid('subject_id');
            $table->ulid('instructor_assignment_id');
            $table->ulid('created_by_membership_id');
            $table->ulid('created_by_user_id');
            $table->ulid('curriculum_id');
            $table->ulid('curriculum_version_id');
            $table->char('create_key', 36);
            $table->string('title', 80);
            $table->string('delivery', 8);
            $table->string('status', 12);
            $table->date('opens_on')->nullable();
            $table->date('closes_on')->nullable();
            $table->unsignedTinyInteger('item_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->char('published_by_user_id', 26)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->char('closed_by_user_id', 26)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->char('cancelled_by_user_id', 26)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['instructor_assignment_id', 'create_key'], 'assessments_create_key_unique');
            $table->unique(['id', 'curriculum_id', 'delivery'], 'assessments_item_scope_unique');
            $table->unique(['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'], 'assessments_take_scope_unique');
            $table->index(['class_section_id', 'class_subject_id', 'status'], 'assessments_class_index');
            $table->index(['institute_id', 'academic_session_id', 'status'], 'assessments_institute_index');

            $section = ['class_section_id', 'session_class_id', 'academic_session_id', 'institute_id'];
            $table->index($section, 'assessments_section_fk_index');
            $table->foreign($section, 'assessments_section_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id'])->on('class_sections')->restrictOnDelete();

            $classSubject = ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'];
            $table->index($classSubject, 'assessments_class_subject_fk_index');
            $table->foreign($classSubject, 'assessments_class_subject_fk')
                ->references(['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'])->on('class_subjects')->restrictOnDelete();

            $assignment = ['instructor_assignment_id', 'class_section_id', 'class_subject_id', 'created_by_membership_id', 'created_by_user_id'];
            $table->index($assignment, 'assessments_assignment_fk_index');
            $table->foreign($assignment, 'assessments_assignment_fk')
                ->references(['id', 'class_section_id', 'class_subject_id', 'membership_id', 'instructor_user_id'])->on('instructor_assignments')->restrictOnDelete();

            $table->index(['curriculum_id', 'academic_level_id', 'subject_id'], 'assessments_curriculum_fk_index');
            $table->foreign(['curriculum_id', 'academic_level_id', 'subject_id'], 'assessments_curriculum_fk')
                ->references(['id', 'academic_level_id', 'subject_id'])->on('curricula')->restrictOnDelete();

            $table->index(['curriculum_version_id', 'curriculum_id'], 'assessments_curriculum_version_fk_index');
            $table->foreign(['curriculum_version_id', 'curriculum_id'], 'assessments_curriculum_version_fk')
                ->references(['id', 'curriculum_id'])->on('curriculum_versions')->restrictOnDelete();

            foreach (['published_by' => 'published_by_user_id', 'closed_by' => 'closed_by_user_id', 'cancelled_by' => 'cancelled_by_user_id'] as $name => $column) {
                $table->index($column, "assessments_{$name}_fk_index");
                $table->foreign($column, "assessments_{$name}_fk")->references('id')->on('users')->restrictOnDelete();
            }
        });

        $checks = [
            'delivery' => "`delivery` in ('in_app', 'paper')",
            'status' => "`status` in ('draft', 'published', 'closed', 'cancelled')",
            'title' => 'char_length(`title`) between 1 and 80',
            'window' => '((`opens_on` is null) = (`closes_on` is null))'
                .' and (`opens_on` is null or (`closes_on` >= `opens_on` and datediff(`closes_on`, `opens_on`) <= 30))'
                ." and (`status` not in ('published', 'closed') or `opens_on` is not null)",
            'published' => "((`status` in ('published', 'closed') and `published_at` is not null) or (`status` = 'draft' and `published_at` is null) or `status` = 'cancelled')"
                .' and ((`published_at` is null) = (`published_by_user_id` is null))',
            'closed' => "(`status` = 'closed') = (`closed_at` is not null and `closed_by_user_id` is not null)",
            'cancelled' => "(`status` = 'cancelled') = (`cancelled_at` is not null and `cancelled_by_user_id` is not null)",
            'items' => "`item_count` between 0 and 20 and (`status` in ('draft', 'cancelled') or `item_count` >= 3)",
            'version' => '`version` >= 1',
            'uuid' => "regexp_like(`create_key`, '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'c')",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `assessments` add constraint `assessments_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
    }
};

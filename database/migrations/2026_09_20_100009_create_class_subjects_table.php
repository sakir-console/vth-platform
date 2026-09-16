<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: a subject a session class teaches. Its level must be the class's
 * level and the subject must be offered for that level in the catalog; the
 * composite key ties it to its class, session and institute and is the
 * parent key for instructor assignments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->ulid('academic_level_id');
            $table->ulid('subject_id');
            $table->string('status', 16);
            $table->timestamp('archived_at')->nullable();
            $table->foreignUlid('archived_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->foreign(['session_class_id', 'academic_session_id', 'institute_id'], 'class_subjects_class_fk')
                ->references(['id', 'academic_session_id', 'institute_id'])->on('session_classes')->restrictOnDelete();
            $table->foreign(['session_class_id', 'academic_level_id'], 'class_subjects_level_fk')
                ->references(['id', 'academic_level_id'])->on('session_classes')->restrictOnDelete();
            $table->foreign(['academic_level_id', 'subject_id'], 'class_subjects_offered_fk')
                ->references(['academic_level_id', 'subject_id'])->on('academic_level_subjects')->restrictOnDelete();
            $table->unique(['session_class_id', 'subject_id'], 'class_subjects_subject_unique');
            $table->unique(['id', 'session_class_id', 'academic_session_id', 'institute_id'], 'class_subjects_scope_unique');
        });

        DB::statement("alter table `class_subjects` add constraint `class_subjects_status_check` check (`status` in ('active', 'archived'))");
        DB::statement("alter table `class_subjects` add constraint `class_subjects_archive_check` check ((`status` = 'archived') = (`archived_at` is not null))");
        DB::statement('alter table `class_subjects` add constraint `class_subjects_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subjects');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: a section of a session class. The composite key ties it to its
 * class, session and institute; (id, session_class_id, academic_session_id,
 * institute_id) is the parent key for enrollments and assignments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->ulid('session_class_id');
            $table->string('name', 32);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16);
            $table->timestamp('archived_at')->nullable();
            $table->foreignUlid('archived_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->foreign(['session_class_id', 'academic_session_id', 'institute_id'], 'class_sections_class_fk')
                ->references(['id', 'academic_session_id', 'institute_id'])->on('session_classes')->restrictOnDelete();
            $table->unique(['session_class_id', 'name'], 'class_sections_name_unique');
            $table->unique(['id', 'session_class_id', 'academic_session_id', 'institute_id'], 'class_sections_scope_unique');
        });

        DB::statement("alter table `class_sections` add constraint `class_sections_status_check` check (`status` in ('active', 'archived'))");
        DB::statement("alter table `class_sections` add constraint `class_sections_archive_check` check ((`status` = 'archived') = (`archived_at` is not null))");
        DB::statement('alter table `class_sections` add constraint `class_sections_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_sections');
    }
};

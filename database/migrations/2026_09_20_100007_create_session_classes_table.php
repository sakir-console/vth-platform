<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: an academic level an institute teaches in one session. The
 * composite key ties it to its session and institute; (id, academic_session_id,
 * institute_id) and (id, academic_level_id) are the parent keys for sections
 * and class subjects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_classes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('institute_id');
            $table->ulid('academic_session_id');
            $table->foreignUlid('academic_level_id')->constrained('academic_levels')->restrictOnDelete();
            $table->string('status', 16);
            $table->timestamp('archived_at')->nullable();
            $table->foreignUlid('archived_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->foreign(['academic_session_id', 'institute_id'], 'session_classes_session_fk')
                ->references(['id', 'institute_id'])->on('academic_sessions')->restrictOnDelete();
            $table->unique(['academic_session_id', 'academic_level_id'], 'session_classes_level_unique');
            $table->unique(['id', 'academic_session_id', 'institute_id'], 'session_classes_scope_unique');
            $table->unique(['id', 'academic_level_id'], 'session_classes_level_scope_unique');
        });

        DB::statement("alter table `session_classes` add constraint `session_classes_status_check` check (`status` in ('active', 'archived'))");
        DB::statement("alter table `session_classes` add constraint `session_classes_archive_check` check ((`status` = 'archived') = (`archived_at` is not null))");
        DB::statement('alter table `session_classes` add constraint `session_classes_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('session_classes');
    }
};

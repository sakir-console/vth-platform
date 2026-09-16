<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: an institute's academic session (school year). draft → active →
 * closed, or draft → closed; at most one active session per institute; closed
 * sessions are immutable. (id, institute_id) is the parent key for classes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16);
            $table->timestamp('activated_at')->nullable();
            $table->foreignUlid('activated_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUlid('closed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('active_institute_id', 26)->nullable()->storedAs("(case when `status` = 'active' then `institute_id` end)");
            $table->timestamps();

            $table->unique(['institute_id', 'name'], 'academic_sessions_name_unique');
            $table->unique('active_institute_id', 'academic_sessions_active_unique');
            $table->unique(['id', 'institute_id'], 'academic_sessions_scope_unique');
            $table->index(['institute_id', 'status', 'starts_on'], 'academic_sessions_institute_status_index');
        });

        DB::statement("alter table `academic_sessions` add constraint `academic_sessions_status_check` check (`status` in ('draft', 'active', 'closed'))");
        DB::statement('alter table `academic_sessions` add constraint `academic_sessions_dates_check` check (`ends_on` > `starts_on`)');
        DB::statement('alter table `academic_sessions` add constraint `academic_sessions_version_check` check (`version` >= 1)');
        DB::statement("alter table `academic_sessions` add constraint `academic_sessions_lifecycle_check` check ((`status` <> 'active' or `activated_at` is not null) and ((`status` = 'closed') = (`closed_at` is not null)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_sessions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-C: the relationship between a guardian account and a student
 * account, verified by one institute. It is separate from phone and email
 * verification (user_identities.verified_at stays unchanged).
 *
 * - open_student_user_id: one live (pending or verified) link per guardian
 *   and child.
 * - open_request_key: one unresolved request per guardian, institute and
 *   normalised username, whether or not such a student exists.
 * - primary_student_user_id: at most one verified primary guardian per child.
 *
 * Declined, rejected, withdrawn and revoked links are kept as history.
 */
return new class extends Migration
{
    private const LIVE = "'pending_verification', 'pending_guardian_acceptance', 'verified'";

    public function up(): void
    {
        Schema::create('guardian_student_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('guardian_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('student_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->string('origin', 24);
            $table->string('status', 32);
            $table->string('relationship', 24);
            $table->boolean('is_primary')->default(false);
            $table->string('requested_student_username', 32)->collation('utf8mb4_bin')->nullable();
            $table->foreignUlid('source_student_application_id')->nullable()->unique()->constrained('student_applications')->restrictOnDelete();
            $table->foreignUlid('linked_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('verified_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('guardian_accepted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('visible_reason', 500)->nullable();
            $table->text('internal_note')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('open_student_user_id', 26)->nullable()
                ->storedAs('(case when `status` in ('.self::LIVE.') then `student_user_id` end)');
            $table->string('open_request_key', 60)->collation('utf8mb4_bin')->nullable()
                ->storedAs("(case when `status` = 'pending_verification' and `origin` = 'guardian_request' then concat(`institute_id`, '/', `requested_student_username`) end)");
            $table->char('primary_student_user_id', 26)->nullable()
                ->storedAs("(case when `status` = 'verified' and `is_primary` = 1 then `student_user_id` end)");
            $table->timestamps();

            $table->unique(['guardian_user_id', 'open_student_user_id'], 'guardian_links_open_student_unique');
            $table->unique(['guardian_user_id', 'open_request_key'], 'guardian_links_open_request_unique');
            $table->unique('primary_student_user_id', 'guardian_links_primary_unique');
            $table->index(['institute_id', 'status', 'created_at'], 'guardian_links_queue_index');
            $table->index(['student_user_id', 'status'], 'guardian_links_student_index');
            $table->index(['guardian_user_id', 'status'], 'guardian_links_guardian_index');
        });

        DB::statement("alter table `guardian_student_links` add constraint `guardian_links_status_check` check (`status` in ('pending_verification', 'pending_guardian_acceptance', 'verified', 'rejected', 'declined', 'withdrawn', 'revoked'))");
        DB::statement("alter table `guardian_student_links` add constraint `guardian_links_origin_check` check (`origin` in ('guardian_request', 'student_application', 'institute_admin'))");
        DB::statement("alter table `guardian_student_links` add constraint `guardian_links_relationship_check` check (`relationship` in ('mother', 'father', 'other_guardian'))");
        DB::statement('alter table `guardian_student_links` add constraint `guardian_links_target_check` check (`student_user_id` is not null or `requested_student_username` is not null)');
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student_links');
    }
};

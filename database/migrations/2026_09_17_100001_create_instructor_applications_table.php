<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-B: a person's request to teach at an approved institute, or the
 * record of an Institute Admin creating an instructor account.
 *
 * The application is institute-owned professional data (designation,
 * message, review outcome); the person's account and sign-in identifiers
 * stay in users and user_identities. open_institute_id is set only while an
 * application is open, so the unique index allows one open application per
 * person and institute. membership_id records the membership that received
 * the Instructor role on approval; memberships never point back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instructor_applications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('applicant_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->string('origin', 16);
            $table->string('status', 32);
            $table->string('designation', 120)->nullable();
            $table->text('applicant_message')->nullable();
            $table->timestamp('declaration_accepted_at')->nullable();
            $table->unsignedSmallInteger('submission_count')->default(0);
            $table->timestamp('first_submitted_at')->nullable();
            $table->timestamp('last_submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUlid('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('membership_id')->nullable()->constrained('institute_memberships')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('open_institute_id', 26)->nullable()
                ->storedAs("(case when `status` in ('pending_institute_approval', 'more_information_required') then `institute_id` end)");
            $table->timestamps();

            $table->unique(['applicant_user_id', 'open_institute_id'], 'instructor_applications_open_unique');
            $table->index(['institute_id', 'status', 'last_submitted_at'], 'instructor_applications_queue_index');
            $table->index(['applicant_user_id', 'created_at'], 'instructor_applications_applicant_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_applications');
    }
};

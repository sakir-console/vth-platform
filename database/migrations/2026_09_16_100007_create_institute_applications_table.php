<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Institute registration applications.
 *
 * Institute fields are nullable while an application is a draft; submission
 * checks completeness. The EIIN is optional (many primary schools have
 * none), stored as a normalised digit string that keeps leading zeros, and
 * only format-checked — never officially verified in V1.
 *
 * open_eiin is set only while an application is under review, so the unique
 * index allows one open application per applicant and EIIN. Different
 * applicants may apply for the same EIIN; registered institutes enforce
 * EIIN uniqueness themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_applications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('applicant_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 32);
            $table->string('institute_name', 200)->nullable();
            $table->string('institute_name_en', 200)->nullable();
            $table->boolean('has_eiin')->nullable();
            $table->string('eiin', 32)->collation('utf8mb4_bin')->nullable();
            $table->string('institute_type', 32)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('division', 32)->nullable();
            $table->string('district', 64)->nullable();
            $table->string('upazila', 100)->nullable();
            $table->string('union_name', 100)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('head_name', 120)->nullable();
            $table->string('head_designation', 120)->nullable();
            $table->unsignedSmallInteger('submission_count')->default(0);
            $table->timestamp('first_submitted_at')->nullable();
            $table->timestamp('last_submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('open_eiin', 32)->collation('utf8mb4_bin')->nullable()
                ->storedAs("(case when `status` in ('pending_global_approval', 'more_information_required') then `eiin` end)");
            $table->timestamps();

            $table->unique(['applicant_user_id', 'open_eiin'], 'institute_applications_open_eiin_unique');
            $table->index(['status', 'last_submitted_at'], 'institute_applications_queue_index');
            $table->index(['applicant_user_id', 'status'], 'institute_applications_applicant_index');
            $table->index('eiin', 'institute_applications_eiin_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_applications');
    }
};

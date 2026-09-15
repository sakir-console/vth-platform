<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registered institutes.
 *
 * The EIIN is unique across every institute, including soft-deleted ones,
 * so a registered EIIN is never reused silently. source_application_id
 * references the approved application; the reference runs one way only
 * (applications do not reference institutes), which avoids a circular
 * foreign key, and its unique index guarantees one institute per
 * application even under concurrent approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 200);
            $table->string('name_en', 200)->nullable();
            $table->string('eiin', 32)->collation('utf8mb4_bin')->nullable()->unique();
            $table->string('type', 32);
            $table->string('address_line', 255);
            $table->string('division', 32);
            $table->string('district', 64);
            $table->string('upazila', 100)->nullable();
            $table->string('union_name', 100)->nullable();
            $table->string('contact_phone', 32);
            $table->string('contact_email', 254)->nullable();
            $table->string('head_name', 120);
            $table->string('head_designation', 120);
            $table->string('status', 16);
            $table->timestamp('status_changed_at')->nullable();
            $table->foreignUlid('source_application_id')->nullable()->unique()->constrained('institute_applications')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUlid('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('setup_completed_at')->nullable();
            $table->foreignUlid('setup_completed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'name'], 'institutes_status_name_index');
            $table->index(['division', 'district'], 'institutes_location_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutes');
    }
};

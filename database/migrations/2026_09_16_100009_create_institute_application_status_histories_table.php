<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only lifecycle history of an institute application.
 *
 * applicant_visible_note is shown to the applicant (and later to the
 * Institute Admin); internal_note is shown only on platform endpoints.
 * snapshot keeps the submitted institute fields for each (re)submission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_application_status_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('application_id')->constrained('institute_applications')->restrictOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignUlid('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 32);
            $table->text('applicant_visible_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['application_id', 'id'], 'application_histories_application_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_application_status_histories');
    }
};

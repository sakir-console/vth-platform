<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user's membership of an institute. One row per user and institute;
 * roles are attached separately so a membership can hold several roles.
 * Membership status is independent of the user's account status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('source', 32);
            $table->foreignUlid('source_application_id')->nullable()->constrained('institute_applications')->restrictOnDelete();
            $table->foreignUlid('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('status_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['institute_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_memberships');
    }
};

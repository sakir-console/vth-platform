<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-scoped roles held by a user (for example Global Admin).
 *
 * Revocation keeps the row. The stored generated column active_role_id is
 * only set while the assignment is not revoked, so the unique index allows
 * one active assignment per user and role while keeping history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_role_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignUlid('granted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('revocation_reason', 500)->nullable();
            $table->char('active_role_id', 26)->nullable()->storedAs('(case when `revoked_at` is null then `role_id` end)');
            $table->timestamps();

            $table->unique(['user_id', 'active_role_id'], 'platform_role_assignments_active_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_role_assignments');
    }
};

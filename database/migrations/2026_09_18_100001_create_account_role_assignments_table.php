<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-C: account-scoped roles held by a user without any institute
 * membership (Guardian). Such a role grants only the person's own dashboard;
 * access to a child always needs an institute-verified guardian link as well.
 * Revoked assignments are kept; one active assignment per user and role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_role_assignments', function (Blueprint $table) {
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

            $table->unique(['user_id', 'active_role_id'], 'account_role_assignments_active_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_role_assignments');
    }
};

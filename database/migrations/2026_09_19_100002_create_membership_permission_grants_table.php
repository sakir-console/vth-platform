<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-D: permissions an Institute Admin explicitly grants to one
 * membership. A grant only counts inside the delegation ceiling of a role the
 * membership holds and while its feature is enabled; it never widens a role.
 * Revoked grants are kept; one active grant per membership and permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_permission_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('membership_id')->constrained('institute_memberships')->restrictOnDelete();
            $table->foreignUlid('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->foreignUlid('granted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('active_permission_id', 26)->nullable()->storedAs('(case when `revoked_at` is null then `permission_id` end)');
            $table->timestamps();

            $table->unique(['membership_id', 'active_permission_id'], 'membership_permission_grants_active_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_permission_grants');
    }
};

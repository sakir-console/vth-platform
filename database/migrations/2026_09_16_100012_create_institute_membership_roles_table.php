<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Institute-scoped roles held by a membership (for example Institute Admin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_membership_roles', function (Blueprint $table) {
            $table->foreignUlid('membership_id')->constrained('institute_memberships')->restrictOnDelete();
            $table->foreignUlid('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignUlid('granted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');

            $table->primary(['membership_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_membership_roles');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: a unique (id, institute_id, user_id) key on memberships, so
 * enrollments and instructor assignments can reference a membership together
 * with the institute and user they record. Additive: `id` is already the
 * primary key, so every existing row satisfies it; no data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institute_memberships', function (Blueprint $table) {
            $table->unique(['id', 'institute_id', 'user_id'], 'institute_memberships_scope_unique');
        });
    }

    /**
     * Fails while enrollments or assignments reference the key. Never run
     * against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('institute_memberships', function (Blueprint $table) {
            $table->dropUnique('institute_memberships_scope_unique');
        });
    }
};

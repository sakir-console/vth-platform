<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (M03): a unique (id, academic_level_id, subject_id) key on
 * curricula, so learning runs and walks can prove the curriculum of exactly
 * their class subject's offering (D-168). Additive: a superset of the
 * primary key; no data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curricula', function (Blueprint $table) {
            $table->unique(['id', 'academic_level_id', 'subject_id'], 'curricula_offering_scope_unique');
        });
    }

    /**
     * Fails while a Phase 4 foreign key uses the key. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        Schema::table('curricula', function (Blueprint $table) {
            $table->dropUnique('curricula_offering_scope_unique');
        });
    }
};

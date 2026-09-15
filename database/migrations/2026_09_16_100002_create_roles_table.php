<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role catalog. A role is either platform-scoped (assigned to a user) or
 * institute-scoped (assigned to a membership). Labels come from the client
 * translations, so no translated columns are stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->collation('utf8mb4_bin')->unique();
            $table->string('scope', 16);
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};

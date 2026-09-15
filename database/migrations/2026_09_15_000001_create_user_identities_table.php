<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in identifiers (phone, email, username) for a user.
 *
 * The identifier is stored in its normalised form with a binary collation,
 * so the application's normaliser is the only equality rule. verified_at
 * stays null until a verification module exists; account approval never sets it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_identities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('identifier', 255)->collation('utf8mb4_bin');
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['type', 'identifier']);
            $table->index(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identities');
    }
};

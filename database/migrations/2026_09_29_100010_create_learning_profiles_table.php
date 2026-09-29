<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (L1): the per-student serialisation row of every learner write.
 * Created before the first learner write's transaction; every learner
 * write locks it FOR UPDATE as its first statement and stores that
 * transaction's instant in updated_at, so a student's learner instants
 * strictly increase (D-167, D-170). It holds no other data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_profiles', function (Blueprint $table) {
            $table->ulid('student_user_id')->primary();
            $table->timestamps(6);

            $table->foreign('student_user_id', 'learning_profiles_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_profiles');
    }
};

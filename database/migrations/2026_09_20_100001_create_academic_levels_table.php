<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: the global catalog of academic levels (NCTB classes). Read-only
 * for institutes and inserted by catalog migrations; a level is an academic
 * class, not curriculum content (future versioned content refers to it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 32)->collation('utf8mb4_bin')->unique('academic_levels_key_unique');
            $table->string('board', 16);
            $table->unsignedTinyInteger('level_number');
            $table->string('name', 100);
            $table->string('name_en', 100);
            $table->unsignedSmallInteger('sort_order');
            $table->string('status', 16);
            $table->timestamps();

            $table->unique(['board', 'level_number'], 'academic_levels_board_level_unique');
        });

        DB::statement("alter table `academic_levels` add constraint `academic_levels_board_check` check (`board` in ('nctb'))");
        DB::statement("alter table `academic_levels` add constraint `academic_levels_status_check` check (`status` in ('active', 'retired'))");
        DB::statement('alter table `academic_levels` add constraint `academic_levels_number_check` check (`level_number` between 1 and 12)');
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_levels');
    }
};

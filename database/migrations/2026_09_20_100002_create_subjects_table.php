<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: the global subject catalog, read-only for institutes and inserted
 * by catalog migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 32)->collation('utf8mb4_bin')->unique('subjects_key_unique');
            $table->string('name', 100);
            $table->string('name_en', 100);
            $table->unsignedSmallInteger('sort_order');
            $table->string('status', 16);
            $table->timestamps();
        });

        DB::statement("alter table `subjects` add constraint `subjects_status_check` check (`status` in ('active', 'retired'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};

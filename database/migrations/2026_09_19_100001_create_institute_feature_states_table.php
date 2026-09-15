<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1D-D: a Global Admin's setting of one feature for one institute. A
 * missing row means the feature's declared default (FeatureKey); rows are
 * created on the first change and updated afterwards, pinned to `version`.
 * History lives in audit_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institute_feature_states', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('institute_id')->constrained('institutes')->restrictOnDelete();
            $table->string('feature_key', 64);
            $table->boolean('enabled');
            $table->string('reason', 500)->nullable();
            $table->foreignUlid('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('changed_at');
            $table->unsignedInteger('version');
            $table->timestamps();

            $table->unique(['institute_id', 'feature_key'], 'institute_feature_states_unique');
        });

        DB::statement("alter table `institute_feature_states` add constraint `institute_feature_states_feature_check` check (`feature_key` in ('instructor_onboarding', 'student_onboarding', 'guardian_links'))");
        DB::statement('alter table `institute_feature_states` add constraint `institute_feature_states_version_check` check (`version` >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_feature_states');
    }
};

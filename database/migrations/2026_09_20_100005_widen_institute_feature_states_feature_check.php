<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2: allows the `academics` feature in institute_feature_states. The
 * broader constraint is added and the narrower one dropped in one ALTER
 * statement, so the column is never unconstrained. The migration that
 * created the original constraint is left unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'alter table `institute_feature_states` '
            ."add constraint `institute_feature_states_feature_key_check` check (`feature_key` in ('instructor_onboarding', 'student_onboarding', 'guardian_links', 'academics')), "
            .'drop check `institute_feature_states_feature_check`',
        );
    }

    /**
     * Fails while an `academics` setting is stored. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        DB::statement(
            'alter table `institute_feature_states` '
            ."add constraint `institute_feature_states_feature_check` check (`feature_key` in ('instructor_onboarding', 'student_onboarding', 'guardian_links')), "
            .'drop check `institute_feature_states_feature_key_check`',
        );
    }
};

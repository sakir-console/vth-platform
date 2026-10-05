<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 (M17): allows the `class_insights` and `assessments` features in
 * institute_feature_states (the D-115 pattern). The broader constraint is
 * added and the narrower one dropped in one ALTER statement, so the column
 * is never unconstrained. Both features are off by default (D-211). The
 * statement takes a metadata lock on the table: run it while the
 * application is quiet. Earlier migrations are left unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'alter table `institute_feature_states` '
            ."add constraint `institute_feature_states_feature_key_v5_check` check (`feature_key` in ('instructor_onboarding', 'student_onboarding', "
            ."'guardian_links', 'academics', 'content_library', 'learning', 'class_insights', 'assessments')), "
            .'drop check `institute_feature_states_feature_key_v4_check`',
        );
    }

    /**
     * Fails while a `class_insights` or `assessments` setting is stored.
     * Never run against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        DB::statement(
            'alter table `institute_feature_states` '
            ."add constraint `institute_feature_states_feature_key_v4_check` check (`feature_key` in ('instructor_onboarding', 'student_onboarding', 'guardian_links', 'academics', 'content_library', 'learning')), "
            .'drop check `institute_feature_states_feature_key_v5_check`',
        );
    }
};

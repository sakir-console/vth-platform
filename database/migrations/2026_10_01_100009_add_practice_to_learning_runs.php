<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 (M09, D-206): a practice run is a Phase 4 run of kind `practice`
 * that names its target misconception. Two ALTER statements (§3.2):
 *
 * 1. the nullable focus_misconception_id, the wider kind CHECK and the
 *    practice CHECK are added before the narrower kind CHECK is dropped
 *    (D-115); every existing row satisfies the new CHECKs;
 * 2. the observation scope unique (a superset of the primary key), the two
 *    foreign keys (MATCH SIMPLE for every other kind: a practice run pins a
 *    practice version targeting its misconception, which the run's
 *    curriculum version declares) with their indexes, and the practice-day
 *    index.
 *
 * The table may hold pilot rows: run it while the application is quiet. A
 * failure between the two statements is recovered fix-forward.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'alter table `learning_runs` '
            .'add column `focus_misconception_id` char(26) null after `focus_learning_concept_id`, '
            ."add constraint `learning_runs_kind_v2_check` check (`kind` in ('lesson', 'review', 'probe', 'practice')), "
            ."add constraint `learning_runs_practice_check` check (((`kind` = 'practice') = (`focus_misconception_id` is not null)) "
            ."and (`kind` <> 'practice' or (`mode` = 'full' and `learning_remediation_id` is null and `max_rounds` = 1))), "
            .'drop check `learning_runs_kind_check`',
        );

        DB::statement(
            'alter table `learning_runs` '
            .'add unique `learning_runs_observation_scope_unique` (`id`, `student_user_id`, `subject_id`, `institute_id`, `class_subject_id`), '
            .'add index `learning_runs_practice_target_fk_index` (`content_version_id`, `focus_misconception_id`), '
            .'add constraint `learning_runs_practice_target_fk` foreign key (`content_version_id`, `focus_misconception_id`) '
            .'references `content_practice_targets` (`content_version_id`, `learning_misconception_id`) on delete restrict, '
            .'add index `learning_runs_focus_misconception_fk_index` (`curriculum_version_id`, `focus_misconception_id`), '
            .'add constraint `learning_runs_focus_misconception_fk` foreign key (`curriculum_version_id`, `focus_misconception_id`) '
            .'references `curriculum_version_misconceptions` (`curriculum_version_id`, `learning_misconception_id`) on delete restrict, '
            .'add index `learning_runs_practice_day_index` (`student_user_id`, `focus_misconception_id`, `started_on`)',
        );
    }

    /**
     * Fails while an observation uses the scope key or a practice run
     * exists. Never run against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        DB::statement(
            'alter table `learning_runs` '
            .'drop foreign key `learning_runs_practice_target_fk`, '
            .'drop foreign key `learning_runs_focus_misconception_fk`',
        );

        DB::statement(
            'alter table `learning_runs` '
            .'drop index `learning_runs_practice_target_fk_index`, '
            .'drop index `learning_runs_focus_misconception_fk_index`, '
            .'drop index `learning_runs_practice_day_index`, '
            .'drop index `learning_runs_observation_scope_unique`, '
            ."add constraint `learning_runs_kind_check` check (`kind` in ('lesson', 'review', 'probe')), "
            .'drop check `learning_runs_practice_check`, '
            .'drop check `learning_runs_kind_v2_check`, '
            .'drop column `focus_misconception_id`',
        );
    }
};

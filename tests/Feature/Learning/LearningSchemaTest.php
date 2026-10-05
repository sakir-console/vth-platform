<?php

/*
| Phase 4 learning tables L1–L11 and the additive uniques M01–M04 (spec
| §3.0–§3.5), with the Phase 5 changes to learning_runs (M09) and the
| observation table L12 in the table list: every named foreign key,
| unique, index, CHECK and generated column; no foreign key targets a
| unique with a nullable column; learner times carry microseconds; no
| reserved words; the raw rows, answers and reward rows the database
| refuses whatever the Actions do; and the reserved children-first erasure
| order, extended by Phase 5 (§3.8). Raw inserts only. The Phase 5 tables
| are declared in detail by Phase5SchemaTest.
*/

require_once __DIR__.'/../../Helpers/Learning.php';
require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentCheckMisconceptionLink;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\Content\Models\ContentCheckQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const LEARNING_TABLES = [
    'learning_badge_awards', 'learning_concept_evidence', 'learning_concept_mastery', 'learning_confusions', 'learning_misconception_observations', 'learning_profiles',
    'learning_remediation_steps', 'learning_remediations', 'learning_responses', 'learning_run_questions', 'learning_runs', 'learning_star_events',
];

/** The reserved erasure order of one child's learner data (spec §3.0, extended by Phase 5 §3.8). */
const LEARNING_ERASURE_ORDER = [
    'learning_misconception_observations', 'learning_badge_awards', 'learning_star_events', 'learning_remediation_steps', 'learning_concept_mastery',
    'learning_concept_evidence', 'learning_confusions', 'learning_responses', 'learning_run_questions', 'learning_runs', 'learning_remediations',
    'assessment_answers', 'assessment_attempts', 'learning_profiles',
];

/**
 * A second student of the world's class with a current enrolment and a
 * learning profile.
 *
 * @param  array<string, mixed>  $world
 * @return array<string, mixed> the world seen from the second student
 */
function learningClassmate(array $world, string $username = 'sp4classmate'): array
{
    $student = studentMemberOf($world['institute'], $username);
    $enrollment = enrollmentFor($world['section'], membershipOf($student, $world['institute']), $world['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($student);

    return [...$world, 'student' => $student, 'enrollment' => $enrollment];
}

beforeEach(function () {
    $this->world = learningWorld();
    $this->concepts = $this->world['outline']['concepts'];
    $this->first = $this->concepts['first'];
    $this->second = $this->concepts['second'];
});

it('creates exactly the twelve learning tables (eleven of Phase 4, the Phase 5 observations)', function () {
    // The two registries (concepts, misconceptions) belong to the Curriculum module.
    $tables = collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and table_name like 'learning\\_%' and table_name not in ('learning_concepts', 'learning_misconceptions')"))
        ->pluck('name')->sort()->values()->all();

    expect($tables)->toBe(LEARNING_TABLES);
});

it('declares each learning table exactly', function (string $table, array $columns, array $foreignKeys, array $uniques, array $indexes, array $checks, array $primary) {
    $primaryKey = collect(DB::select("select column_name as c from information_schema.key_column_usage where table_schema = database() and table_name = ? and constraint_name = 'PRIMARY' order by ordinal_position", [$table]))->pluck('c')->all();

    expect(p4Columns($table))->toBe($columns)
        ->and(p4ForeignKeys($table))->toBe($foreignKeys)
        ->and(p4Indexes($table, true))->toBe($uniques)
        ->and(p4Indexes($table, false))->toBe($indexes)
        ->and(p4ConstraintNames($table, 'CHECK'))->toBe(collect($checks)->map(fn (string $name): string => "{$table}_{$name}_check")->sort()->values()->all())
        ->and($primaryKey)->toBe($primary);
})->with([
    'L1' => ['learning_profiles',
        ['student_user_id' => 'char(26)', 'created_at' => 'timestamp(6) null', 'updated_at' => 'timestamp(6) null'],
        [
            'learning_profiles_user_fk' => ['users', ['student_user_id'], ['id']],
        ],
        [],
        [],
        [],
        ['student_user_id'],
    ],
    'L2' => ['learning_remediations',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'institute_id' => 'char(26)', 'academic_session_id' => 'char(26)', 'session_class_id' => 'char(26)', 'student_enrollment_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'academic_level_id' => 'char(26)', 'subject_id' => 'char(26)', 'curriculum_id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'root_learning_concept_id' => 'char(26)', 'origin_content_id' => 'char(26) null', 'origin_content_anchor' => 'varchar(8) null', 'status' => 'varchar(12)', 'resolution' => 'varchar(24) null', 'current_learning_concept_id' => 'char(26) null', 'current_action' => 'varchar(16) null', 'current_depth' => 'tinyint unsigned null', 'current_attempt' => 'tinyint unsigned null', 'probes_used' => 'tinyint unsigned', 'start_key' => 'char(36)', 'active_subject_id' => 'char(26) null stored', 'started_at' => 'timestamp(6)', 'ended_at' => 'timestamp(6) null', 'created_at' => 'timestamp(6) null', 'updated_at' => 'timestamp(6) null'],
        [
            'learning_remediations_class_subject_fk' => ['class_subjects', ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'], ['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id']],
            'learning_remediations_current_fk' => ['curriculum_version_concepts', ['curriculum_version_id', 'current_learning_concept_id'], ['curriculum_version_id', 'learning_concept_id']],
            'learning_remediations_curriculum_fk' => ['curricula', ['curriculum_id', 'academic_level_id', 'subject_id'], ['id', 'academic_level_id', 'subject_id']],
            'learning_remediations_curriculum_version_fk' => ['curriculum_versions', ['curriculum_version_id', 'curriculum_id'], ['id', 'curriculum_id']],
            'learning_remediations_enrollment_fk' => ['student_enrollments', ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'], ['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id']],
            'learning_remediations_origin_fk' => ['contents', ['origin_content_id', 'curriculum_id', 'origin_content_anchor'], ['id', 'curriculum_id', 'anchor']],
            'learning_remediations_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
            'learning_remediations_root_fk' => ['curriculum_version_concepts', ['curriculum_version_id', 'root_learning_concept_id'], ['curriculum_version_id', 'learning_concept_id']],
        ],
        [
            'learning_remediations_active_unique' => ['student_user_id', 'active_subject_id'],
            'learning_remediations_reward_scope_unique' => ['id', 'student_user_id', 'subject_id', 'root_learning_concept_id'],
            'learning_remediations_run_scope_unique' => ['id', 'student_user_id', 'subject_id'],
            'learning_remediations_start_key_unique' => ['student_user_id', 'start_key'],
            'learning_remediations_step_scope_unique' => ['id', 'student_user_id', 'subject_id', 'curriculum_version_id'],
        ],
        [
            'learning_remediations_class_subject_fk_index' => ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'],
            'learning_remediations_cooldown_index' => ['student_user_id', 'root_learning_concept_id', 'status', 'ended_at'],
            'learning_remediations_current_fk_index' => ['curriculum_version_id', 'current_learning_concept_id'],
            'learning_remediations_curriculum_fk_index' => ['curriculum_id', 'academic_level_id', 'subject_id'],
            'learning_remediations_curriculum_version_fk_index' => ['curriculum_version_id', 'curriculum_id'],
            'learning_remediations_enrollment_fk_index' => ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'],
            'learning_remediations_origin_fk_index' => ['origin_content_id', 'curriculum_id', 'origin_content_anchor'],
            'learning_remediations_root_fk_index' => ['curriculum_version_id', 'root_learning_concept_id'],
        ],
        ['action', 'anchor', 'attempt', 'depth', 'ended', 'origin', 'pointer', 'probes', 'resolution', 'resolution_status', 'status', 'uuid'],
        ['id'],
    ],
    'L3' => ['learning_runs',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'institute_id' => 'char(26)', 'academic_session_id' => 'char(26)', 'session_class_id' => 'char(26)', 'student_enrollment_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'academic_level_id' => 'char(26)', 'subject_id' => 'char(26)', 'curriculum_id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'content_id' => 'char(26)', 'content_anchor' => 'varchar(8)', 'content_version_id' => 'char(26)', 'kind' => 'varchar(8)', 'mode' => 'varchar(12)', 'focus_learning_concept_id' => 'char(26) null', 'focus_misconception_id' => 'char(26) null', 'learning_remediation_id' => 'char(26) null', 'status' => 'varchar(12)', 'outcome' => 'varchar(8) null', 'closed_reason' => 'varchar(24) null', 'current_variant' => 'varchar(16) null', 'variants_seen_mask' => 'tinyint unsigned', 'explain_again_count' => 'smallint unsigned', 'round_number' => 'tinyint unsigned', 'max_rounds' => 'tinyint unsigned', 'start_key' => 'char(36)', 'open_target' => 'varchar(40) null stored', 'started_on' => 'date', 'started_at' => 'timestamp(6)', 'last_activity_at' => 'timestamp(6)', 'ended_at' => 'timestamp(6) null', 'ended_on' => 'date null', 'created_at' => 'timestamp(6) null', 'updated_at' => 'timestamp(6) null'],
        [
            'learning_runs_class_subject_fk' => ['class_subjects', ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'], ['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id']],
            'learning_runs_content_fk' => ['contents', ['content_id', 'curriculum_id', 'content_anchor'], ['id', 'curriculum_id', 'anchor']],
            'learning_runs_content_version_fk' => ['content_versions', ['content_version_id', 'content_id'], ['id', 'content_id']],
            'learning_runs_curriculum_fk' => ['curricula', ['curriculum_id', 'academic_level_id', 'subject_id'], ['id', 'academic_level_id', 'subject_id']],
            'learning_runs_curriculum_version_fk' => ['curriculum_versions', ['curriculum_version_id', 'curriculum_id'], ['id', 'curriculum_id']],
            'learning_runs_enrollment_fk' => ['student_enrollments', ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'], ['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id']],
            'learning_runs_focus_fk' => ['content_version_concepts', ['content_version_id', 'focus_learning_concept_id'], ['content_version_id', 'learning_concept_id']],
            'learning_runs_focus_misconception_fk' => ['curriculum_version_misconceptions', ['curriculum_version_id', 'focus_misconception_id'], ['curriculum_version_id', 'learning_misconception_id']],
            'learning_runs_practice_target_fk' => ['content_practice_targets', ['content_version_id', 'focus_misconception_id'], ['content_version_id', 'learning_misconception_id']],
            'learning_runs_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
            'learning_runs_remediation_fk' => ['learning_remediations', ['learning_remediation_id', 'student_user_id', 'subject_id'], ['id', 'student_user_id', 'subject_id']],
        ],
        [
            'learning_runs_observation_scope_unique' => ['id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'],
            'learning_runs_open_unique' => ['student_user_id', 'open_target'],
            'learning_runs_start_key_unique' => ['student_user_id', 'start_key'],
            'learning_runs_subject_scope_unique' => ['id', 'student_user_id', 'subject_id'],
            'learning_runs_version_scope_unique' => ['id', 'student_user_id', 'content_version_id'],
        ],
        [
            'learning_runs_activity_index' => ['student_user_id', 'status', 'last_activity_at'],
            'learning_runs_class_subject_fk_index' => ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'],
            'learning_runs_class_subject_index' => ['institute_id', 'class_subject_id', 'started_at'],
            'learning_runs_content_fk_index' => ['content_id', 'curriculum_id', 'content_anchor'],
            'learning_runs_content_index' => ['student_user_id', 'session_class_id', 'content_id', 'status'],
            'learning_runs_content_version_fk_index' => ['content_version_id', 'content_id'],
            'learning_runs_curriculum_fk_index' => ['curriculum_id', 'academic_level_id', 'subject_id'],
            'learning_runs_curriculum_version_fk_index' => ['curriculum_version_id', 'curriculum_id'],
            'learning_runs_day_index' => ['student_user_id', 'institute_id', 'started_on'],
            'learning_runs_enrollment_fk_index' => ['student_enrollment_id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'],
            'learning_runs_focus_fk_index' => ['content_version_id', 'focus_learning_concept_id'],
            'learning_runs_focus_misconception_fk_index' => ['curriculum_version_id', 'focus_misconception_id'],
            'learning_runs_practice_day_index' => ['student_user_id', 'focus_misconception_id', 'started_on'],
            'learning_runs_practice_target_fk_index' => ['content_version_id', 'focus_misconception_id'],
            'learning_runs_remediation_fk_index' => ['learning_remediation_id', 'student_user_id', 'subject_id'],
            'learning_runs_study_day_index' => ['student_user_id', 'status', 'ended_on'],
        ],
        ['anchor', 'closed', 'closed_reason', 'ended', 'ended_on', 'explaining', 'focus', 'kind_v2', 'mask', 'mode', 'mode_kind', 'outcome', 'outcome_status', 'practice', 'probe', 'read', 'review', 'rounds', 'status', 'uuid', 'variant'],
        ['id'],
    ],
    'L4' => ['learning_run_questions',
        ['id' => 'char(26)', 'learning_run_id' => 'char(26)', 'student_user_id' => 'char(26)', 'content_version_id' => 'char(26)', 'round_number' => 'tinyint unsigned', 'position' => 'tinyint unsigned', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'created_at' => 'timestamp(6)'],
        [
            'learning_run_questions_concept_fk' => ['content_check_question_concepts', ['content_check_question_id', 'learning_concept_id'], ['content_check_question_id', 'learning_concept_id']],
            'learning_run_questions_question_fk' => ['content_check_questions', ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'], ['id', 'content_version_id', 'type', 'lineage_id']],
            'learning_run_questions_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'content_version_id'], ['id', 'student_user_id', 'content_version_id']],
        ],
        [
            'learning_run_questions_question_unique' => ['learning_run_id', 'round_number', 'content_check_question_id'],
            'learning_run_questions_response_scope_unique' => ['id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'],
            'learning_run_questions_slot_unique' => ['learning_run_id', 'round_number', 'position'],
        ],
        [
            'learning_run_questions_concept_fk_index' => ['content_check_question_id', 'learning_concept_id'],
            'learning_run_questions_question_fk_index' => ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'],
            'learning_run_questions_run_fk_index' => ['learning_run_id', 'student_user_id', 'content_version_id'],
        ],
        ['position', 'round', 'type'],
        ['id'],
    ],
    'L5' => ['learning_responses',
        ['id' => 'char(26)', 'learning_run_question_id' => 'char(26)', 'learning_run_id' => 'char(26)', 'student_user_id' => 'char(26)', 'round_number' => 'tinyint unsigned', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'option_id' => 'char(26) null', 'number_value' => 'int null', 'arrangement' => 'varchar(16) null', 'is_correct' => 'tinyint(1)', 'is_evidence' => 'tinyint(1)', 'request_key' => 'char(36)', 'answered_on' => 'date', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_responses_option_fk' => ['content_check_options', ['option_id', 'content_check_question_id', 'is_correct'], ['id', 'content_check_question_id', 'is_correct']],
            'learning_responses_run_question_fk' => ['learning_run_questions', ['learning_run_question_id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'], ['id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id']],
        ],
        [
            'learning_responses_key_unique' => ['learning_run_id', 'request_key'],
            'learning_responses_question_unique' => ['learning_run_question_id'],
            'learning_responses_reward_scope_unique' => ['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id'],
        ],
        [
            'learning_responses_day_index' => ['student_user_id', 'answered_on'],
            'learning_responses_eligibility_index' => ['student_user_id', 'question_lineage_id', 'answered_on'],
            'learning_responses_option_fk_index' => ['option_id', 'content_check_question_id', 'is_correct'],
            'learning_responses_run_question_fk_index' => ['learning_run_question_id', 'learning_run_id', 'student_user_id', 'round_number', 'content_check_question_id', 'question_type', 'question_lineage_id', 'learning_concept_id'],
            'learning_responses_student_index' => ['student_user_id', 'occurred_at'],
        ],
        ['answer', 'arrangement', 'number_range', 'round', 'type', 'uuid'],
        ['id'],
    ],
    'L6' => ['learning_confusions',
        ['id' => 'char(26)', 'learning_run_id' => 'char(26)', 'student_user_id' => 'char(26)', 'content_version_id' => 'char(26)', 'trigger_kind' => 'varchar(12)', 'from_variant' => 'varchar(16)', 'to_variant' => 'varchar(16)', 'block_lineage_id' => 'char(26) null', 'request_key' => 'char(36) null', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_confusions_block_fk' => ['content_blocks', ['content_version_id', 'block_lineage_id', 'from_variant'], ['content_version_id', 'lineage_id', 'variant']],
            'learning_confusions_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'content_version_id'], ['id', 'student_user_id', 'content_version_id']],
        ],
        [
            'learning_confusions_key_unique' => ['learning_run_id', 'request_key'],
        ],
        [
            'learning_confusions_block_fk_index' => ['content_version_id', 'block_lineage_id', 'from_variant'],
            'learning_confusions_run_fk_index' => ['learning_run_id', 'student_user_id', 'content_version_id'],
            'learning_confusions_student_index' => ['student_user_id', 'occurred_at'],
        ],
        ['block', 'key', 'trigger_kind', 'uuid', 'variants'],
        ['id'],
    ],
    'L7' => ['learning_concept_evidence',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'subject_id' => 'char(26)', 'source' => 'varchar(16)', 'learning_run_id' => 'char(26) null', 'round_number' => 'tinyint unsigned null', 'answered_count' => 'tinyint unsigned', 'correct_count' => 'tinyint unsigned', 'passed' => 'tinyint(1)', 'local_date' => 'date', 'from_state' => 'varchar(12) null', 'to_state' => 'varchar(12)', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_concept_evidence_concept_fk' => ['learning_concepts', ['learning_concept_id', 'subject_id'], ['id', 'subject_id']],
            'learning_concept_evidence_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
            'learning_concept_evidence_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'subject_id'], ['id', 'student_user_id', 'subject_id']],
        ],
        [
            'learning_concept_evidence_reward_scope_unique' => ['id', 'student_user_id', 'learning_concept_id', 'passed'],
            'learning_concept_evidence_round_unique' => ['learning_run_id', 'round_number', 'learning_concept_id'],
            'learning_concept_evidence_scope_unique' => ['id', 'student_user_id', 'learning_concept_id'],
        ],
        [
            'learning_concept_evidence_concept_fk_index' => ['learning_concept_id', 'subject_id'],
            'learning_concept_evidence_fold_index' => ['student_user_id', 'learning_concept_id', 'occurred_at', 'id'],
            'learning_concept_evidence_profile_fk_index' => ['student_user_id'],
            'learning_concept_evidence_run_fk_index' => ['learning_run_id', 'student_user_id', 'subject_id'],
        ],
        ['counts', 'round', 'source', 'source_ref', 'states'],
        ['id'],
    ],
    'L8' => ['learning_concept_mastery',
        ['student_user_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'subject_id' => 'char(26)', 'state' => 'varchar(12)', 'consecutive_failed' => 'tinyint unsigned', 'rounds_passed' => 'smallint unsigned', 'rounds_failed' => 'smallint unsigned', 'provisional_on' => 'date null', 'mastered_on' => 'date null', 'review_due_on' => 'date null', 'last_evidence_id' => 'char(26)', 'last_evidence_at' => 'timestamp(6)', 'created_at' => 'timestamp(6) null', 'updated_at' => 'timestamp(6) null'],
        [
            'learning_concept_mastery_concept_fk' => ['learning_concepts', ['learning_concept_id', 'subject_id'], ['id', 'subject_id']],
            'learning_concept_mastery_evidence_fk' => ['learning_concept_evidence', ['last_evidence_id', 'student_user_id', 'learning_concept_id'], ['id', 'student_user_id', 'learning_concept_id']],
            'learning_concept_mastery_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
        ],
        [],
        [
            'learning_concept_mastery_concept_fk_index' => ['learning_concept_id', 'subject_id'],
            'learning_concept_mastery_evidence_fk_index' => ['last_evidence_id', 'student_user_id', 'learning_concept_id'],
            'learning_concept_mastery_review_index' => ['student_user_id', 'review_due_on'],
            'learning_concept_mastery_subject_index' => ['student_user_id', 'subject_id', 'state'],
        ],
        ['consecutive', 'mastered', 'provisional', 'review', 'state'],
        ['student_user_id', 'learning_concept_id'],
    ],
    'L9' => ['learning_remediation_steps',
        ['id' => 'char(26)', 'learning_remediation_id' => 'char(26)', 'student_user_id' => 'char(26)', 'subject_id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'seq' => 'smallint unsigned', 'learning_concept_id' => 'char(26)', 'depth' => 'tinyint unsigned', 'outcome' => 'varchar(20)', 'learning_run_id' => 'char(26) null', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_remediation_steps_concept_fk' => ['curriculum_version_concepts', ['curriculum_version_id', 'learning_concept_id'], ['curriculum_version_id', 'learning_concept_id']],
            'learning_remediation_steps_remediation_fk' => ['learning_remediations', ['learning_remediation_id', 'student_user_id', 'subject_id', 'curriculum_version_id'], ['id', 'student_user_id', 'subject_id', 'curriculum_version_id']],
            'learning_remediation_steps_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'subject_id'], ['id', 'student_user_id', 'subject_id']],
        ],
        [
            'learning_remediation_steps_run_unique' => ['learning_run_id'],
            'learning_remediation_steps_seq_unique' => ['learning_remediation_id', 'seq'],
        ],
        [
            'learning_remediation_steps_concept_fk_index' => ['curriculum_version_id', 'learning_concept_id'],
            'learning_remediation_steps_remediation_fk_index' => ['learning_remediation_id', 'student_user_id', 'subject_id', 'curriculum_version_id'],
            'learning_remediation_steps_run_fk_index' => ['learning_run_id', 'student_user_id', 'subject_id'],
        ],
        ['depth', 'outcome', 'run', 'seq'],
        ['id'],
    ],
    'L10' => ['learning_star_events',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'learning_run_id' => 'char(26)', 'subject_id' => 'char(26)', 'reason' => 'varchar(20)', 'award_ref' => 'char(26)', 'amount' => 'tinyint unsigned', 'learning_response_id' => 'char(26) null', 'response_correct' => 'tinyint(1) null', 'response_evidence' => 'tinyint(1) null', 'response_lineage_id' => 'char(26) null', 'learning_concept_evidence_id' => 'char(26) null', 'learning_concept_id' => 'char(26) null', 'evidence_passed' => 'tinyint(1) null', 'learning_remediation_id' => 'char(26) null', 'local_date' => 'date', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_star_events_evidence_fk' => ['learning_concept_evidence', ['learning_concept_evidence_id', 'student_user_id', 'learning_concept_id', 'evidence_passed'], ['id', 'student_user_id', 'learning_concept_id', 'passed']],
            'learning_star_events_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
            'learning_star_events_remediation_fk' => ['learning_remediations', ['learning_remediation_id', 'student_user_id', 'subject_id', 'award_ref'], ['id', 'student_user_id', 'subject_id', 'root_learning_concept_id']],
            'learning_star_events_response_fk' => ['learning_responses', ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'response_lineage_id'], ['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id']],
            'learning_star_events_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'subject_id'], ['id', 'student_user_id', 'subject_id']],
        ],
        [
            'learning_star_events_award_unique' => ['student_user_id', 'reason', 'award_ref'],
            'learning_star_events_concept_day_unique' => ['student_user_id', 'reason', 'learning_concept_id', 'local_date'],
        ],
        [
            'learning_star_events_day_index' => ['student_user_id', 'local_date'],
            'learning_star_events_evidence_fk_index' => ['learning_concept_evidence_id', 'student_user_id', 'learning_concept_id', 'evidence_passed'],
            'learning_star_events_profile_fk_index' => ['student_user_id'],
            'learning_star_events_remediation_fk_index' => ['learning_remediation_id', 'student_user_id', 'subject_id', 'award_ref'],
            'learning_star_events_response_fk_index' => ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'response_lineage_id'],
            'learning_star_events_run_fk_index' => ['learning_run_id', 'student_user_id', 'subject_id'],
        ],
        ['amount', 'answer', 'evidence', 'reason', 'ref', 'remediation', 'review'],
        ['id'],
    ],
    'L11' => ['learning_badge_awards',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'learning_run_id' => 'char(26)', 'subject_id' => 'char(26)', 'badge_key' => 'varchar(24)', 'instance_key' => 'char(26) null', 'instance_scope' => 'varchar(26) stored', 'curriculum_version_id' => 'char(26) null', 'local_date' => 'date', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_badge_awards_profile_fk' => ['learning_profiles', ['student_user_id'], ['student_user_id']],
            'learning_badge_awards_run_fk' => ['learning_runs', ['learning_run_id', 'student_user_id', 'subject_id'], ['id', 'student_user_id', 'subject_id']],
            'learning_badge_awards_topic_fk' => ['curriculum_topics', ['curriculum_version_id', 'instance_key'], ['curriculum_version_id', 'lineage_id']],
        ],
        [
            'learning_badge_awards_award_unique' => ['student_user_id', 'badge_key', 'instance_scope'],
        ],
        [
            'learning_badge_awards_profile_fk_index' => ['student_user_id'],
            'learning_badge_awards_run_fk_index' => ['learning_run_id', 'student_user_id', 'subject_id'],
            'learning_badge_awards_student_index' => ['student_user_id', 'occurred_at'],
            'learning_badge_awards_topic_fk_index' => ['curriculum_version_id', 'instance_key'],
        ],
        ['badge_key', 'instance', 'topic'],
        ['id'],
    ],
]);

it('adds the four scope uniques to existing tables (M01–M04)', function () {
    expect(p4Indexes('student_enrollments', true)['student_enrollments_learning_scope_unique'])->toBe(['id', 'student_user_id', 'institute_id', 'academic_session_id', 'session_class_id'])
        ->and(p4Indexes('class_subjects', true)['class_subjects_learning_scope_unique'])->toBe(['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'])
        ->and(p4Indexes('curricula', true)['curricula_offering_scope_unique'])->toBe(['id', 'academic_level_id', 'subject_id'])
        ->and(p4Indexes('content_blocks', true)['content_blocks_variant_scope_unique'])->toBe(['content_version_id', 'lineage_id', 'variant']);
});

it('accepts the learning feature and refuses unknown feature keys (M19, widened again by Phase 5 M17)', function () {
    $insert = fn (string $key) => DB::table('institute_feature_states')->insert([
        'id' => newUlid(), 'institute_id' => $this->world['institute']->id, 'feature_key' => $key, 'enabled' => true, 'version' => 1,
        'changed_by_user_id' => $this->world['admin']->id, 'changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    learningRefused(fn () => $insert('rewards'));
    $insert('learning');

    expect(p4ConstraintNames('institute_feature_states', 'CHECK'))->toContain('institute_feature_states_feature_key_v5_check')
        ->and(p4ConstraintNames('institute_feature_states', 'CHECK'))->not->toContain('institute_feature_states_feature_key_v4_check')
        ->and(p4ConstraintNames('institute_feature_states', 'CHECK'))->not->toContain('institute_feature_states_feature_key_v3_check')
        ->and(DB::table('institute_feature_states')->where('feature_key', 'learning')->count())->toBe(1);
});

it('never lets a Phase 4 foreign key target a unique with a nullable column', function () {
    $tables = [...LEARNING_TABLES, 'content_check_questions', 'content_check_question_translations', 'content_check_question_concepts', 'content_check_options',
        'content_check_option_translations', 'content_check_items', 'content_check_item_translations', 'content_slides', 'content_slide_translations'];
    $checked = 0;

    foreach ($tables as $table) {
        foreach (p4ForeignKeys($table) as $name => [$parent, , $parentColumns]) {
            $primary = collect(DB::select("select column_name as c from information_schema.key_column_usage where table_schema = database() and table_name = ? and constraint_name = 'PRIMARY' order by ordinal_position", [$parent]))->pluck('c')->all();
            $targets = array_filter([...p4Indexes($parent, true), 'PRIMARY' => $primary], fn (array $columns): bool => $columns === $parentColumns);

            expect($targets)->not->toBeEmpty("{$name} references no full unique key of {$parent}");

            $parentTypes = p4Columns($parent);

            foreach ($parentColumns as $column) {
                expect($parentTypes[$column])->not->toContain(' null', "{$name} targets the nullable column {$parent}.{$column}");
            }

            $checked++;
        }
    }

    // 54 Phase 4 keys, the two practice keys of learning_runs (M09) and the seven keys of the observations (L12).
    expect($checked)->toBe(63);
});

it('stores learner times with microseconds and names no column with a reserved word', function () {
    $reserved = collect(DB::select('select word as word from information_schema.keywords where reserved = 1'))->pluck('word')->map(fn ($word) => strtoupper((string) $word))->all();

    foreach (LEARNING_TABLES as $table) {
        foreach (p4Columns($table) as $column => $type) {
            if (str_starts_with($type, 'timestamp')) {
                expect($type)->toStartWith('timestamp(6)', "{$table}.{$column}");
            }

            expect(in_array(strtoupper($column), $reserved, true))->toBeFalse("{$table}.{$column} is a reserved word");
        }
    }

    expect($reserved)->toContain('TRIGGER')
        ->and(p4Columns('learning_confusions'))->toHaveKey('trigger_kind');
});

it('proves a run\'s enrolment, class subject, curriculum, content and version belong together', function () {
    $world = $this->world;
    $classmate = learningClassmate($world);
    $otherClass = sessionClassFor(academicSessionFor($world['institute'], $world['admin'], ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $world['admin']);
    $otherClassSubject = classSubjectFor($otherClass, $world['admin'], 'mathematics');
    $english = publishedOutline(curriculumFor($world['author'], 'english'), $world['author'], $world['reviewer'], 'english');
    $englishContent = contentFor($english['version']->curriculum, $world['author']);
    $otherContent = contentFor($world['curriculum'], $world['author'], ContentAnchor::Concept);
    $otherVersion = contentVersionFor($otherContent, $world['curriculumVersion'], $world['author'], null, ['status' => ContentVersionStatus::Published], $world['reviewer']);
    $insert = fn (array $state) => DB::table('learning_runs')->insert(learningRunRow($world, $state));

    learningRefused(fn () => $insert(['student_enrollment_id' => $classmate['enrollment']->id]));
    learningRefused(fn () => $insert(['student_user_id' => $classmate['student']->id]));
    learningRefused(fn () => $insert(['class_subject_id' => $otherClassSubject->id]));
    learningRefused(fn () => $insert(['curriculum_id' => $english['version']->curriculum_id]));
    learningRefused(fn () => $insert(['curriculum_version_id' => $english['version']->id]));
    learningRefused(fn () => $insert(['content_id' => $englishContent->id]));
    learningRefused(fn () => $insert(['content_version_id' => $otherVersion->id]));
    learningRefused(fn () => $insert(['content_anchor' => 'concept']));
    // The focus of a review is a concept the pinned version declares.
    learningRefused(fn () => $insert(['kind' => 'review', 'focus_learning_concept_id' => $this->second->id, 'max_rounds' => 1]));

    learningRunFor($world, ['kind' => 'review', 'focus_learning_concept_id' => $this->first->id, 'max_rounds' => 1]);
    learningRunFor($classmate);

    expect(DB::table('learning_runs')->count())->toBe(2);
});

it('refuses runs whose lifecycle columns disagree', function (array $state) {
    learningRefused(fn () => DB::table('learning_runs')->insert(learningRunRow($this->world, $state)));
})->with([
    'an unknown kind' => [['kind' => 'quiz']],
    'a practice run without its misconception' => [['kind' => 'practice', 'max_rounds' => 1, 'focus_learning_concept_id' => '01jbcdefghjkmnpqrstvwxyz12']],
    'a probe outside a walk' => [['kind' => 'probe', 'mode' => 'check_only', 'current_variant' => null, 'variants_seen_mask' => 0, 'status' => 'checking', 'round_number' => 1, 'max_rounds' => 1]],
    'a check-only lesson' => [['mode' => 'check_only', 'current_variant' => null, 'variants_seen_mask' => 0, 'status' => 'checking', 'round_number' => 1]],
    'a full run without a variant' => [['current_variant' => null]],
    'an unknown variant' => [['current_variant' => 'funny']],
    'a mask of 32' => [['variants_seen_mask' => 32]],
    'three rounds' => [['max_rounds' => 3]],
    'a round beyond the maximum' => [['max_rounds' => 1, 'round_number' => 2]],
    'completed without an outcome' => [['status' => 'completed', 'ended_at' => '2026-09-28 10:00:00.000000', 'ended_on' => '2026-09-28']],
    'completed without ended_at' => [['status' => 'completed', 'outcome' => 'passed']],
    'an ended_on without ended_at' => [['ended_on' => '2026-09-28']],
    'an ended_at without ended_on' => [['status' => 'expired', 'closed_reason' => 'idle', 'ended_at' => '2026-09-28 10:00:00.000000']],
    'expired without a reason' => [['status' => 'expired', 'ended_at' => '2026-09-28 10:00:00.000000', 'ended_on' => '2026-09-28']],
    'a reason while open' => [['closed_reason' => 'idle']],
    'an outcome while open' => [['outcome' => 'passed']],
    'an unknown closed reason' => [['status' => 'expired', 'closed_reason' => 'tired', 'ended_at' => '2026-09-28 10:00:00.000000', 'ended_on' => '2026-09-28']],
    'a lesson with a focus outside a walk' => [['focus_learning_concept_id' => '01jbcdefghjkmnpqrstvwxyz12']],
    'a review without a focus' => [['kind' => 'review', 'max_rounds' => 1]],
    'a start key that is not a lower-case UUID' => [['start_key' => '5F0C1A2B-0000-4000-8000-000000000000']],
    'an unknown anchor' => [['content_anchor' => 'page']],
]);

it('allows one open run per student and target, and any number of ended ones', function () {
    $ended = ['status' => 'completed', 'outcome' => 'passed', 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()];

    learningRunFor($this->world);
    learningRefused(fn () => learningRunFor($this->world));
    learningRefused(fn () => learningRunFor($this->world, ['status' => 'checking', 'round_number' => 1]));
    learningRunFor($this->world, $ended);
    learningRunFor($this->world, $ended);
    learningRunFor($this->world, ['kind' => 'review', 'focus_learning_concept_id' => $this->first->id, 'max_rounds' => 1]);
    learningRefused(fn () => learningRunFor($this->world, ['kind' => 'review', 'focus_learning_concept_id' => $this->first->id, 'max_rounds' => 1]));

    $run = learningRunFor(learningClassmate($this->world));
    learningRefused(fn () => DB::table('learning_runs')->insert(learningRunRow($this->world, ['start_key' => DB::table('learning_runs')->where('student_user_id', $this->world['student']->id)->value('start_key')])));

    expect(DB::table('learning_runs')->where('student_user_id', $this->world['student']->id)->count())->toBe(4)
        ->and(DB::table('learning_runs')->where('id', $run->id)->value('open_target'))->toBe('lesson:'.$this->world['content']->id)
        ->and(DB::table('learning_runs')->whereNotNull('open_target')->where('kind', 'review')->value('open_target'))->toBe('review:'.$this->first->id);
});

it('allows one active walk per student and subject, and keys walk runs to their walk', function () {
    $walk = remediationFor($this->world);
    $ended = ['status' => 'resolved', 'resolution' => 'no_gap_found', 'ended_at' => learningStamp(), 'current_learning_concept_id' => null, 'current_action' => null, 'current_depth' => null, 'current_attempt' => null];

    learningRefused(fn () => remediationFor($this->world));
    remediationFor($this->world, $ended);
    remediationFor($this->world, [...$ended, 'status' => 'abandoned', 'resolution' => 'left']);
    learningRefused(fn () => remediationFor($this->world, [...$ended, 'status' => 'abandoned', 'resolution' => 'no_gap_found']));
    learningRefused(fn () => remediationFor($this->world, [...$ended, 'status' => 'superseded', 'resolution' => 'left']));
    learningRefused(fn () => remediationFor($this->world, [...$ended, 'current_learning_concept_id' => $this->first->id, 'current_action' => 'probe', 'current_depth' => 1, 'current_attempt' => 1]));
    learningRefused(fn () => remediationFor($this->world, ['root_learning_concept_id' => learningConceptFor('outside_the_pin', $this->world['author'])->id, 'status' => 'resolved', 'resolution' => 'no_gap_found', 'ended_at' => learningStamp()]));
    learningRefused(fn () => remediationFor($this->world, [...$ended, 'origin_content_id' => $this->world['content']->id]));
    learningRefused(fn () => remediationFor($this->world, [...$ended, 'probes_used' => 51]));

    $probe = ['kind' => 'probe', 'mode' => 'check_only', 'current_variant' => null, 'variants_seen_mask' => 0, 'status' => 'checking', 'round_number' => 1, 'max_rounds' => 1,
        'focus_learning_concept_id' => $this->first->id, 'learning_remediation_id' => $walk->id];
    $run = learningRunFor($this->world, $probe);
    $classmate = learningClassmate($this->world);
    learningRefused(fn () => DB::table('learning_runs')->insert(learningRunRow($classmate, [...$probe, 'start_key' => learningKey()])));

    expect($walk->active_subject_id)->toBe($this->world['classSubject']->subject_id)
        ->and($run->open_target)->toBe('walk:'.$walk->id)
        ->and(DB::table('learning_remediations')->whereNull('active_subject_id')->count())->toBe(2);
});

it('proves drawn questions, answers and confusions against the pinned version', function () {
    $version = $this->world['version'];
    $run = learningRunFor($this->world, ['status' => 'checking', 'round_number' => 1]);
    $choice = checkQuestionFor($version, 'choice', 1, $this->first);
    $correct = checkOptionFor($choice, 1, true);
    $wrong = checkOptionFor($choice, 2);
    $unlinked = checkQuestionFor($version, 'choice', 2);
    $other = contentVersionFor(contentFor($this->world['curriculum'], $this->world['author'], ContentAnchor::Concept), $this->world['curriculumVersion'], $this->world['author']);
    contentConceptFor($other, $this->first);
    $foreign = checkQuestionFor($other, 'choice', 1, $this->first);
    $foreignOption = checkOptionFor($foreign, 1, true);

    learningRefused(fn () => runQuestionFor($run, $foreign));
    learningRefused(fn () => runQuestionFor($run, $unlinked));
    learningRefused(fn () => runQuestionFor($run, $choice, 1, 1, ['question_type' => 'number']));
    learningRefused(fn () => runQuestionFor($run, $choice, 1, 1, ['question_lineage_id' => newUlid()]));
    learningRefused(fn () => runQuestionFor($run, $choice, 1, 1, ['learning_concept_id' => $this->second->id]));
    learningRefused(fn () => runQuestionFor($run, $choice, 3));
    learningRefused(fn () => runQuestionFor($run, $choice, 1, 6));

    $drawn = runQuestionFor($run, $choice);
    learningRefused(fn () => runQuestionFor($run, $choice, 1, 2));
    learningRefused(fn () => runQuestionFor($run, checkQuestionFor($version, 'number', 3, $this->first), 1, 1));

    learningRefused(fn () => responseFor($drawn, ['option_id' => $foreignOption->id]));
    learningRefused(fn () => responseFor($drawn, ['option_id' => $correct->id, 'is_correct' => false]));
    learningRefused(fn () => responseFor($drawn, ['option_id' => $wrong->id, 'is_correct' => true]));
    learningRefused(fn () => responseFor($drawn, ['round_number' => 2]));
    learningRefused(fn () => responseFor($drawn, ['question_lineage_id' => newUlid()]));
    learningRefused(fn () => responseFor($drawn, ['request_key' => 'not-a-uuid']));

    responseFor($drawn);
    learningRefused(fn () => responseFor($drawn, ['option_id' => $wrong->id, 'is_correct' => false]));

    $confusion = fn (array $state) => DB::table('learning_confusions')->insert([
        'id' => newUlid(), 'learning_run_id' => $run->id, 'student_user_id' => $run->student_user_id, 'content_version_id' => $run->content_version_id,
        'trigger_kind' => 'learner', 'from_variant' => 'primary', 'to_variant' => 'simpler_words', 'request_key' => learningKey(), 'occurred_at' => learningStamp(), ...$state,
    ]);
    $block = blockFor($version, BlockType::Paragraph, Variant::Drawing);

    learningRefused(fn () => $confusion(['block_lineage_id' => $block->lineage_id]));
    learningRefused(fn () => $confusion(['block_lineage_id' => newUlid(), 'from_variant' => 'drawing']));
    learningRefused(fn () => $confusion(['content_version_id' => $other->id]));
    learningRefused(fn () => $confusion(['trigger_kind' => 'check_round']));
    learningRefused(fn () => $confusion(['trigger_kind' => 'check_round', 'request_key' => null, 'block_lineage_id' => $block->lineage_id, 'from_variant' => 'drawing']));
    learningRefused(fn () => $confusion(['trigger_kind' => 'teacher']));
    learningRefused(fn () => $confusion(['request_key' => null]));
    learningRefused(fn () => $confusion(['to_variant' => 'funny']));

    $confusion(['block_lineage_id' => $block->lineage_id, 'from_variant' => 'drawing']);
    $confusion(['trigger_kind' => 'check_round', 'request_key' => null]);

    expect(DB::table('learning_run_questions')->count())->toBe(1)
        ->and(DB::table('learning_responses')->count())->toBe(1)
        ->and(DB::table('learning_confusions')->count())->toBe(2);
});

it('refuses answers whose shape does not fit the question type', function () {
    $version = $this->world['version'];
    $run = learningRunFor($this->world, ['status' => 'checking', 'round_number' => 1]);
    $choice = checkQuestionFor($version, 'choice', 1, $this->first);
    checkOptionFor($choice, 1, true);
    $match = checkQuestionFor($version, 'match', 2, $this->first);
    $order = checkQuestionFor($version, 'order', 3, $this->first);
    $number = checkQuestionFor($version, 'number', 4, $this->first);
    $drawnChoice = runQuestionFor($run, $choice, 1, 1);
    $drawnMatch = runQuestionFor($run, $match, 1, 2);
    $drawnOrder = runQuestionFor($run, $order, 1, 3);
    $drawnNumber = runQuestionFor($run, $number, 1, 4);

    learningRefused(fn () => responseFor($drawnChoice, ['arrangement' => '1,2,3']));
    learningRefused(fn () => responseFor($drawnChoice, ['option_id' => null]));
    learningRefused(fn () => responseFor($drawnMatch, ['arrangement' => null]));
    learningRefused(fn () => responseFor($drawnOrder, ['arrangement' => '1,2']));
    learningRefused(fn () => responseFor($drawnOrder, ['arrangement' => '6,1,2']));
    learningRefused(fn () => responseFor($drawnOrder, ['arrangement' => '1,2,3,4,5,1']));
    learningRefused(fn () => responseFor($drawnOrder, ['arrangement' => '1, 2, 3']));
    learningRefused(fn () => responseFor($drawnOrder, ['number_value' => 3]));
    learningRefused(fn () => responseFor($drawnNumber, ['number_value' => null]));
    learningRefused(fn () => responseFor($drawnNumber, ['number_value' => 100000]));

    responseFor($drawnMatch, ['arrangement' => '2,3,1', 'is_correct' => false]);
    responseFor($drawnOrder, ['arrangement' => '1,2,3']);
    responseFor($drawnNumber, ['number_value' => -99999, 'is_correct' => false]);

    expect(DB::table('learning_responses')->pluck('arrangement')->filter()->sort()->values()->all())->toBe(['1,2,3', '2,3,1']);
});

it('proves evidence, mastery and walk steps against the student, subject and pinned version', function () {
    $run = learningRunFor($this->world, ['status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()]);
    $classmate = learningClassmate($this->world);
    $englishConcept = learningConceptFor('p4_english_idea', $this->world['author'], 'english');

    $evidence = evidenceFor($run, $this->first->id);
    learningRefused(fn () => evidenceFor($run, $this->first->id));
    learningRefused(fn () => evidenceFor($run, $this->first->id, ['student_user_id' => $classmate['student']->id]));
    learningRefused(fn () => evidenceFor($run, $englishConcept->id, ['subject_id' => $englishConcept->subject_id]));
    learningRefused(fn () => evidenceFor($run, $englishConcept->id));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['source' => 'assessment']));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['round_number' => null]));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['answered_count' => 0, 'correct_count' => 0]));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['answered_count' => 6, 'correct_count' => 6]));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['correct_count' => 2]));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['to_state' => 'not_started']));
    learningRefused(fn () => evidenceFor($run, $this->second->id, ['round_number' => 3]));
    evidenceFor($run, $this->second->id, ['round_number' => 2, 'passed' => false, 'correct_count' => 0, 'from_state' => 'provisional', 'to_state' => 'learning']);

    $mastery = fn (array $state) => DB::table('learning_concept_mastery')->insert([
        'student_user_id' => $this->world['student']->id, 'learning_concept_id' => $this->first->id, 'subject_id' => $this->first->subject_id, 'state' => 'provisional',
        'provisional_on' => now()->toDateString(), 'review_due_on' => now()->addDay()->toDateString(), 'last_evidence_id' => $evidence->id, 'last_evidence_at' => learningStamp(),
        'created_at' => learningStamp(), 'updated_at' => learningStamp(), ...$state,
    ]);

    learningRefused(fn () => $mastery(['student_user_id' => $classmate['student']->id]));
    learningRefused(fn () => $mastery(['last_evidence_id' => newUlid()]));
    learningRefused(fn () => $mastery(['learning_concept_id' => $this->second->id]));
    learningRefused(fn () => $mastery(['state' => 'struggling', 'provisional_on' => null, 'consecutive_failed' => 0]));
    learningRefused(fn () => $mastery(['state' => 'mastered', 'provisional_on' => null, 'mastered_on' => now()->toDateString()]));
    learningRefused(fn () => $mastery(['state' => 'mastered', 'provisional_on' => null, 'review_due_on' => null, 'mastered_on' => now()->toDateString(), 'consecutive_failed' => 1]));
    learningRefused(fn () => $mastery(['provisional_on' => null]));
    learningRefused(fn () => $mastery(['consecutive_failed' => 100, 'state' => 'struggling', 'provisional_on' => null]));
    // The threshold lives in MasteryMachine, not in the CHECK.
    $mastery(['state' => 'learning', 'provisional_on' => null, 'consecutive_failed' => 3]);
    learningRefused(fn () => $mastery([]));

    $walk = remediationFor($this->world);
    $step = fn (array $state) => DB::table('learning_remediation_steps')->insert([
        'id' => newUlid(), 'learning_remediation_id' => $walk->id, 'student_user_id' => $walk->student_user_id, 'subject_id' => $walk->subject_id,
        'curriculum_version_id' => $walk->curriculum_version_id, 'seq' => 1, 'learning_concept_id' => $this->first->id, 'depth' => 1, 'outcome' => 'skipped_mastered',
        'occurred_at' => learningStamp(), ...$state,
    ]);

    learningRefused(fn () => $step(['learning_concept_id' => learningConceptFor('outside_the_pin', $this->world['author'])->id]));
    learningRefused(fn () => $step(['outcome' => 'probe_failed']));
    learningRefused(fn () => $step(['learning_run_id' => $run->id]));
    learningRefused(fn () => $step(['seq' => 0]));
    learningRefused(fn () => $step(['outcome' => 'guessed']));
    learningRefused(fn () => $step(['student_user_id' => $classmate['student']->id]));
    $step([]);
    learningRefused(fn () => $step(['learning_concept_id' => $this->second->id]));
    $step(['seq' => 2, 'outcome' => 'learn_passed', 'learning_run_id' => $run->id, 'depth' => 1]);
    learningRefused(fn () => $step(['seq' => 3, 'outcome' => 'learn_failed', 'learning_run_id' => $run->id]));

    expect(DB::table('learning_concept_evidence')->count())->toBe(2)
        ->and(DB::table('learning_concept_mastery')->count())->toBe(1)
        ->and(DB::table('learning_remediation_steps')->count())->toBe(2);
});

it('refuses star rows that are not proven by their answer, evidence or walk', function () {
    $world = $this->world;
    $run = learningRunFor($world, ['status' => 'checking', 'round_number' => 1]);
    $otherRun = learningRunFor($world, ['status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()]);
    $choice = checkQuestionFor($world['version'], 'choice', 1, $this->first);
    checkOptionFor($choice, 1, true);
    checkOptionFor($choice, 2);
    $number = checkQuestionFor($world['version'], 'number', 2, $this->first);
    $right = responseFor(runQuestionFor($run, $choice, 1, 1));
    $wrongAnswer = responseFor(runQuestionFor($run, $number, 1, 2), ['number_value' => 5, 'is_correct' => false]);
    $repeat = responseFor(runQuestionFor($otherRun, $choice, 1, 1), ['is_evidence' => false]);
    $answerStar = fn ($response, array $state = [], $in = null) => starFor($in ?? ($response->learning_run_id === $run->id ? $run : $otherRun), 'correct_answer', $response->question_lineage_id, [
        'learning_response_id' => $response->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $response->question_lineage_id, ...$state,
    ]);

    learningRefused(fn () => $answerStar($wrongAnswer));
    learningRefused(fn () => $answerStar($wrongAnswer, ['response_correct' => false]));
    learningRefused(fn () => $answerStar($repeat));
    learningRefused(fn () => $answerStar($repeat, ['response_evidence' => false]));
    learningRefused(fn () => starFor($otherRun, 'correct_answer', $right->question_lineage_id, [
        'learning_response_id' => $right->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $right->question_lineage_id,
    ]));
    learningRefused(fn () => $answerStar($right, ['award_ref' => $number->lineage_id]));
    learningRefused(fn () => $answerStar($right, ['response_lineage_id' => $number->lineage_id, 'award_ref' => $number->lineage_id]));
    learningRefused(fn () => starFor($run, 'correct_answer', $right->question_lineage_id));
    learningRefused(fn () => starFor($run, 'lesson_finished', $world['content']->id, ['learning_response_id' => $right->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $right->question_lineage_id]));
    $answerStar($right);
    // One answer star per lineage, ever: a correct evidence answer to the same lineage in another run earns nothing.
    $thirdRun = learningRunFor($world, ['status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()]);
    $again = responseFor(runQuestionFor($thirdRun, $choice, 1, 1));
    learningRefused(fn () => $answerStar($again, [], $thirdRun));

    learningRefused(fn () => starFor($run, 'lesson_finished', $world['content']->id, ['amount' => 0]));
    learningRefused(fn () => starFor($run, 'lesson_finished', $world['content']->id, ['amount' => 21]));
    learningRefused(fn () => starFor($run, 'lesson_finished', 'NOT-A-LOWER-CASE-ULID-0000'));
    learningRefused(fn () => starFor($run, 'bonus', $world['content']->id));
    starFor($run, 'lesson_finished', $world['content']->id, ['amount' => 20]);
    learningRefused(fn () => starFor($otherRun, 'lesson_finished', $world['content']->id));

    $classmate = learningClassmate($world);
    $classmateRun = learningRunFor($classmate);
    learningRefused(fn () => starFor($classmateRun, 'correct_answer', $right->question_lineage_id, [
        'learning_response_id' => $right->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $right->question_lineage_id,
    ]));
    starFor($classmateRun, 'lesson_finished', $world['content']->id);

    expect(DB::table('learning_star_events')->count())->toBe(3)
        ->and($again->is_correct)->toBeTrue()
        ->and($again->is_evidence)->toBeTrue();
});

it('refuses mastery, refresher and walk stars that do not name their proof', function () {
    $world = $this->world;
    $completed = ['status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()];
    $review = fn () => learningRunFor($world, ['kind' => 'review', 'focus_learning_concept_id' => $this->first->id, 'max_rounds' => 1, ...$completed]);
    $reviewA = $review();
    $reviewB = $review();
    $passedA = evidenceFor($reviewA, $this->first->id, ['to_state' => 'mastered', 'from_state' => 'provisional']);
    $passedB = evidenceFor($reviewB, $this->first->id);
    $failed = evidenceFor($reviewB, $this->second->id, ['passed' => false, 'correct_count' => 0, 'to_state' => 'learning']);
    $evidenceStar = fn ($run, string $reason, string $ref, $evidence, array $state = []) => starFor($run, $reason, $ref, [
        'learning_concept_evidence_id' => $evidence->id, 'learning_concept_id' => $evidence->learning_concept_id, 'evidence_passed' => true, ...$state,
    ]);

    learningRefused(fn () => $evidenceStar($reviewA, 'concept_mastered', $this->second->id, $passedA));
    learningRefused(fn () => $evidenceStar($reviewA, 'concept_mastered', $this->first->id, $passedA, ['learning_concept_id' => $this->second->id, 'award_ref' => $this->second->id]));
    learningRefused(fn () => starFor($reviewA, 'concept_mastered', $this->first->id));
    $evidenceStar($reviewA, 'concept_mastered', $this->first->id, $passedA);
    learningRefused(fn () => $evidenceStar($reviewB, 'concept_mastered', $this->first->id, $passedB));

    learningRefused(fn () => $evidenceStar($reviewB, 'review_passed', $reviewB->id, $failed));
    learningRefused(fn () => $evidenceStar($reviewB, 'review_passed', $reviewB->id, $failed, ['evidence_passed' => false]));
    learningRefused(fn () => $evidenceStar($reviewB, 'review_passed', $reviewA->id, $passedB));
    learningRefused(fn () => starFor($reviewB, 'review_passed', $reviewB->id));
    $evidenceStar($reviewA, 'review_passed', $reviewA->id, $passedA);
    // At most one refresher star per concept and date.
    learningRefused(fn () => $evidenceStar($reviewB, 'review_passed', $reviewB->id, $passedB));
    $evidenceStar($reviewB, 'review_passed', $reviewB->id, $passedB, ['local_date' => now()->addDay()->toDateString()]);

    $walk = remediationFor($world, ['status' => 'resolved', 'resolution' => 'foundation_fixed', 'ended_at' => learningStamp(),
        'current_learning_concept_id' => null, 'current_action' => null, 'current_depth' => null, 'current_attempt' => null]);
    $walkRun = learningRunFor($world, ['focus_learning_concept_id' => $this->first->id, 'learning_remediation_id' => $walk->id, ...$completed]);

    learningRefused(fn () => starFor($walkRun, 'foundation_fixed', $this->first->id, ['learning_remediation_id' => $walk->id]));
    learningRefused(fn () => starFor($walkRun, 'foundation_fixed', $this->second->id));
    learningRefused(fn () => starFor($walkRun, 'lesson_finished', $world['content']->id, ['learning_remediation_id' => $walk->id]));
    starFor($walkRun, 'foundation_fixed', $this->second->id, ['learning_remediation_id' => $walk->id]);
    learningRefused(fn () => starFor($walkRun, 'foundation_fixed', $this->second->id, ['learning_remediation_id' => $walk->id]));

    expect(DB::table('learning_star_events')->count())->toBe(4);
});

it('refuses badge rows that repeat or name no real topic', function () {
    $world = $this->world;
    $run = learningRunFor($world);
    $topic = $world['outline']['topics'][0];
    $version = $world['curriculumVersion']->id;

    badgeFor($run, 'first_lesson');
    learningRefused(fn () => badgeFor($run, 'first_lesson'));
    learningRefused(fn () => badgeFor($run, 'lessons_100'));
    learningRefused(fn () => badgeFor($run, 'topic_mastered'));
    learningRefused(fn () => badgeFor($run, 'topic_mastered', ['instance_key' => $topic->lineage_id]));
    learningRefused(fn () => badgeFor($run, 'topic_mastered', ['instance_key' => newUlid(), 'curriculum_version_id' => $version]));
    learningRefused(fn () => badgeFor($run, 'topic_mastered', ['instance_key' => $topic->lineage_id, 'curriculum_version_id' => learningWorldOtherVersion($world)]));
    learningRefused(fn () => badgeFor($run, 'streak_3', ['instance_key' => $topic->lineage_id, 'curriculum_version_id' => $version]));
    learningRefused(fn () => badgeFor($run, 'first_mastered', ['learning_run_id' => learningRunFor(learningClassmate($world))->id]));

    $topicBadge = badgeFor($run, 'topic_mastered', ['instance_key' => $topic->lineage_id, 'curriculum_version_id' => $version]);
    badgeFor($run, 'topic_mastered', ['instance_key' => $world['outline']['topics'][1]->lineage_id, 'curriculum_version_id' => $version]);
    learningRefused(fn () => badgeFor($run, 'topic_mastered', ['instance_key' => $topic->lineage_id, 'curriculum_version_id' => $version]));

    expect(DB::table('learning_badge_awards')->where('student_user_id', $world['student']->id)->count())->toBe(3)
        ->and($topicBadge->instance_scope)->toBe($topic->lineage_id)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'first_lesson')->value('instance_scope'))->toBe('');
});

it('erases one child\'s learning data children-first in the reserved order without touching another child\'s rows', function () {
    $world = $this->world;
    $classmate = learningClassmate($world);
    // Phase 5 (§3.8): an observation of a linked question and an in-app attempt with an answer per child.
    [$instructor, $instructorMembership] = instructorMember($world['institute'], '01977777744');
    $assignment = assignmentFor($world['section'], $world['classSubject'], $instructorMembership, $world['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $assessmentWorld = [...$world, 'instructor' => $instructor, 'instructorMembership' => $instructorMembership, 'assignment' => $assignment];
    $misconception = p5MisconceptionFor($world['curriculumVersion'], $this->first, 'p4_erasure_mistake', $world['author']);
    $bank = p5QuestionSetFor($assessmentWorld, ['choice', 'choice', 'number'], $this->first);
    $assessment = p5AssessmentFor($assessmentWorld, ['status' => 'published']);
    $item = p5ItemFor($assessment, $bank['questions'][0]);
    $scripted = function (array $world) use ($misconception, $assessment, $item) {
        $walk = remediationFor($world);
        $run = learningRunFor($world, ['status' => 'checking', 'round_number' => 1, 'focus_learning_concept_id' => $this->first->id, 'learning_remediation_id' => $walk->id]);
        $question = DB::table('content_check_questions')->where('content_version_id', $world['version']->id)->where('type', 'order')->first()
            ?? checkQuestionFor($world['version'], 'order', 1, $this->first);
        $drawn = runQuestionFor($run, ContentCheckQuestion::query()->findOrFail($question->id));
        $response = responseFor($drawn);
        DB::table('learning_confusions')->insert([
            'id' => newUlid(), 'learning_run_id' => $run->id, 'student_user_id' => $run->student_user_id, 'content_version_id' => $run->content_version_id,
            'trigger_kind' => 'check_round', 'from_variant' => 'primary', 'to_variant' => 'primary', 'occurred_at' => learningStamp(),
        ]);
        $evidence = evidenceFor($run, $this->first->id);
        DB::table('learning_concept_mastery')->insert([
            'student_user_id' => $run->student_user_id, 'learning_concept_id' => $this->first->id, 'subject_id' => $run->subject_id, 'state' => 'provisional',
            'provisional_on' => now()->toDateString(), 'review_due_on' => now()->addDay()->toDateString(), 'last_evidence_id' => $evidence->id, 'last_evidence_at' => learningStamp(),
        ]);
        DB::table('learning_remediation_steps')->insert([
            'id' => newUlid(), 'learning_remediation_id' => $walk->id, 'student_user_id' => $walk->student_user_id, 'subject_id' => $walk->subject_id,
            'curriculum_version_id' => $walk->curriculum_version_id, 'seq' => 1, 'learning_concept_id' => $this->first->id, 'depth' => 1, 'outcome' => 'probe_failed',
            'learning_run_id' => $run->id, 'occurred_at' => learningStamp(),
        ]);
        starFor($run, 'correct_answer', $response->question_lineage_id, [
            'learning_response_id' => $response->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $response->question_lineage_id,
        ]);
        badgeFor($run, 'first_lesson');
        $choice = ContentCheckQuestion::query()->where('content_version_id', $world['version']->id)->where('type', 'choice')->first()
            ?? checkQuestionFor($world['version'], 'choice', 2, $this->first);
        $right = DB::table('content_check_options')->where('content_check_question_id', $choice->id)->where('is_correct', true)->first() ?? checkOptionFor($choice, 1, true);
        $wrong = DB::table('content_check_options')->where('content_check_question_id', $choice->id)->where('is_correct', false)->first() ?? checkOptionFor($choice, 2);
        $link = DB::table('content_check_misconception_links')->where('content_check_option_id', $wrong->id)->exists()
            ? ContentCheckMisconceptionLink::query()->where('content_check_option_id', $wrong->id)->firstOrFail()
            : p5LinkFor($choice, $misconception, ContentCheckOption::query()->findOrFail($wrong->id));
        p5ObservationFor(responseFor(runQuestionFor($run, $choice, 1, 2), ['option_id' => $right->id]), $link);
        p5AnswerFor(p5AttemptFor($assessment, $world['enrollment']), $item);
    };

    $scripted($world);
    $scripted($classmate);
    $student = $world['student']->id;

    foreach (LEARNING_ERASURE_ORDER as $table) {
        expect(DB::table($table)->where('student_user_id', $student)->count())->toBeGreaterThan(0, $table);
    }

    // Out of order, the restrict keys refuse: a run still has its answers.
    learningRefused(fn () => DB::table('learning_runs')->where('student_user_id', $student)->delete());

    DB::transaction(function () use ($student) {
        DB::table('learning_profiles')->where('student_user_id', $student)->lockForUpdate()->first();

        foreach (LEARNING_ERASURE_ORDER as $table) {
            DB::table($table)->where('student_user_id', $student)->delete();
        }
    });

    foreach (LEARNING_ERASURE_ORDER as $table) {
        expect(DB::table($table)->where('student_user_id', $student)->count())->toBe(0, $table)
            ->and(DB::table($table)->where('student_user_id', $classmate['student']->id)->count())->toBeGreaterThan(0, $table);
    }
});

/**
 * A second published version of the world's curriculum, with the same outline.
 *
 * @param  array<string, mixed>  $world
 */
function learningWorldOtherVersion(array $world): string
{
    $next = curriculumVersionFor($world['curriculum'], $world['author']);
    copyOutline($world['curriculumVersion'], $next, [$world['outline']['topics'][0]->lineage_id]);

    return $next->id;
}

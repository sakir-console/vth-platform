<?php

/*
| The Phase 5 data model (spec §3): the twelve new tables C1–C3, T10, T11,
| L12 and A1–A6 with every column, foreign key, unique, index and CHECK;
| the changes to existing tables (M01, M02, M06, M09, M17, M18) with the
| CHECK replacements added wider first; no Phase 5 foreign key targets a
| unique with a nullable column; every Phase 5 identifier is at most 64
| characters; the database guarantees of §3.7 by direct inserts; the
| extended erasure order of §3.8; and the committed-data table list of
| the concurrency tests. Raw inserts only.
*/

require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CommittedTestData;

uses(RefreshDatabase::class);

const P5_TABLES = [
    'assessment_answers', 'assessment_attempts', 'assessment_items', 'assessment_paper_marks', 'assessment_paper_sheets', 'assessments',
    'content_check_misconception_links', 'content_practice_targets', 'curriculum_misconception_translations', 'curriculum_version_misconceptions',
    'learning_misconception_observations', 'learning_misconceptions',
];

/** Named keys and CHECKs Phase 5 adds to existing tables (M01, M02, M06, M09, M17). */
const P5_EXISTING_TABLE_NAMES = [
    'student_enrollments' => ['student_enrollments_section_scope_unique'],
    'instructor_assignments' => ['instructor_assignments_assessment_scope_unique'],
    'contents' => ['contents_kind_scope_unique', 'contents_kind_v2_check'],
    'learning_runs' => [
        'learning_runs_kind_v2_check', 'learning_runs_practice_check', 'learning_runs_observation_scope_unique', 'learning_runs_practice_target_fk',
        'learning_runs_practice_target_fk_index', 'learning_runs_focus_misconception_fk', 'learning_runs_focus_misconception_fk_index', 'learning_runs_practice_day_index',
    ],
    'institute_feature_states' => ['institute_feature_states_feature_key_v5_check'],
];

/**
 * A foreign key of a Phase 5 table as p4ForeignKeys() lists it.
 *
 * @param  list<string>  $columns
 * @param  list<string>|null  $parentColumns  the child columns' names when null
 * @return array{0: string, 1: list<string>, 2: list<string>}
 */
function p5Fk(string $parent, array $columns, ?array $parentColumns = null): array
{
    return [$parent, $columns, $parentColumns ?? $columns];
}

/**
 * The primary key columns of a table, in order.
 *
 * @return list<string>
 */
function p5PrimaryKey(string $table): array
{
    return collect(DB::select("select column_name as c from information_schema.key_column_usage where table_schema = database() and table_name = ? and constraint_name = 'PRIMARY' order by ordinal_position", [$table]))->pluck('c')->all();
}

beforeEach(function () {
    $this->world = p5World(rosterSize: 2);
    $this->first = $this->world['outline']['concepts']['first'];
    $this->second = $this->world['outline']['concepts']['second'];
    $this->catalogue = $this->world['catalogue'];
});

it('creates exactly the twelve Phase 5 tables', function () {
    $placeholders = implode(', ', array_fill(0, count(P5_TABLES), '?'));
    $tables = collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and table_name in ({$placeholders})", P5_TABLES))
        ->pluck('name')->sort()->values()->all();
    $assessment = collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and table_name like 'assessment%'"))
        ->pluck('name')->sort()->values()->all();

    expect($tables)->toBe(P5_TABLES)
        ->and($assessment)->toBe(['assessment_answers', 'assessment_attempts', 'assessment_items', 'assessment_paper_marks', 'assessment_paper_sheets', 'assessments']);
});

it('declares each Phase 5 table exactly', function (string $table, array $columns, array $foreignKeys, array $uniques, array $indexes, array $checks, array $primary) {
    expect(p4Columns($table))->toBe($columns)
        ->and(p4ForeignKeys($table))->toBe($foreignKeys)
        ->and(p4Indexes($table, true))->toBe($uniques)
        ->and(p4Indexes($table, false))->toBe($indexes)
        ->and(p4ConstraintNames($table, 'CHECK'))->toBe(collect($checks)->map(fn (string $name): string => "{$table}_{$name}_check")->sort()->values()->all())
        ->and(p5PrimaryKey($table))->toBe($primary);
})->with([
    'C1' => ['learning_misconceptions',
        ['id' => 'char(26)', 'subject_id' => 'char(26)', 'key' => 'varchar(64)', 'created_by_user_id' => 'char(26)', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        [
            'learning_misconceptions_created_by_fk' => p5Fk('users', ['created_by_user_id'], ['id']),
            'learning_misconceptions_subject_fk' => p5Fk('subjects', ['subject_id'], ['id']),
        ],
        [
            'learning_misconceptions_key_unique' => ['subject_id', 'key'],
            'learning_misconceptions_subject_scope_unique' => ['id', 'subject_id'],
        ],
        ['learning_misconceptions_created_by_fk_index' => ['created_by_user_id']],
        ['key'],
        ['id'],
    ],
    'C2' => ['curriculum_version_misconceptions',
        ['id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'subject_id' => 'char(26)', 'learning_misconception_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'position' => 'smallint unsigned', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        [
            'curriculum_version_misconceptions_concept_fk' => p5Fk('curriculum_version_concepts', ['curriculum_version_id', 'learning_concept_id']),
            'curriculum_version_misconceptions_registry_fk' => p5Fk('learning_misconceptions', ['learning_misconception_id', 'subject_id'], ['id', 'subject_id']),
            'curriculum_version_misconceptions_version_fk' => p5Fk('curriculum_versions', ['curriculum_version_id', 'subject_id'], ['id', 'subject_id']),
        ],
        [
            'curriculum_version_misconceptions_concept_scope_unique' => ['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'],
            'curriculum_version_misconceptions_misconception_unique' => ['curriculum_version_id', 'learning_misconception_id'],
            'curriculum_version_misconceptions_position_unique' => ['curriculum_version_id', 'position'],
        ],
        [
            'curriculum_version_misconceptions_concept_fk_index' => ['curriculum_version_id', 'learning_concept_id'],
            'curriculum_version_misconceptions_registry_fk_index' => ['learning_misconception_id', 'subject_id'],
            'curriculum_version_misconceptions_version_fk_index' => ['curriculum_version_id', 'subject_id'],
        ],
        ['position'],
        ['id'],
    ],
    'C3' => ['curriculum_misconception_translations',
        ['curriculum_version_misconception_id' => 'char(26)', 'locale' => 'varchar(8)', 'title' => 'varchar(120) null', 'learner_title' => 'varchar(80) null', 'teacher_tip' => 'varchar(400) null', 'guardian_tip' => 'varchar(240) null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['curriculum_misconception_translations_fk' => p5Fk('curriculum_version_misconceptions', ['curriculum_version_misconception_id'], ['id'])],
        [],
        [],
        ['guardian_tip', 'learner_title', 'locale', 'not_empty', 'teacher_tip', 'title'],
        ['curriculum_version_misconception_id', 'locale'],
    ],
    'T10' => ['content_check_misconception_links',
        ['id' => 'char(26)', 'content_version_id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'content_check_option_id' => 'char(26) null', 'option_correct' => 'tinyint(1) null', 'number_value' => 'int null', 'learning_misconception_id' => 'char(26)', 'created_at' => 'timestamp'],
        [
            'content_check_misconception_links_misconception_fk' => p5Fk('curriculum_version_misconceptions', ['curriculum_version_id', 'learning_misconception_id']),
            'content_check_misconception_links_option_fk' => p5Fk('content_check_options', ['content_check_option_id', 'content_check_question_id', 'option_correct'], ['id', 'content_check_question_id', 'is_correct']),
            'content_check_misconception_links_question_fk' => p5Fk('content_check_questions', ['content_check_question_id', 'content_version_id'], ['id', 'content_version_id']),
            'content_check_misconception_links_type_fk' => p5Fk('content_check_questions', ['content_check_question_id', 'question_type'], ['id', 'type']),
            'content_check_misconception_links_version_fk' => p5Fk('content_versions', ['content_version_id', 'curriculum_version_id'], ['id', 'curriculum_version_id']),
        ],
        [
            'content_check_misconception_links_number_unique' => ['content_check_question_id', 'number_value'],
            'content_check_misconception_links_option_unique' => ['content_check_option_id'],
            'content_check_misconception_links_scope_unique' => ['id', 'content_check_question_id', 'learning_misconception_id'],
        ],
        [
            'content_check_misconception_links_lookup_index' => ['learning_misconception_id', 'content_version_id'],
            'content_check_misconception_links_misconception_fk_index' => ['curriculum_version_id', 'learning_misconception_id'],
            'content_check_misconception_links_option_fk_index' => ['content_check_option_id', 'content_check_question_id', 'option_correct'],
            'content_check_misconception_links_question_fk_index' => ['content_check_question_id', 'content_version_id'],
            'content_check_misconception_links_type_fk_index' => ['content_check_question_id', 'question_type'],
            'content_check_misconception_links_version_fk_index' => ['content_version_id', 'curriculum_version_id'],
        ],
        ['answer', 'number_range', 'type', 'wrong_option'],
        ['id'],
    ],
    'T11' => ['content_practice_targets',
        ['content_version_id' => 'char(26)', 'content_id' => 'char(26)', 'content_kind' => 'varchar(16)', 'curriculum_version_id' => 'char(26)', 'learning_misconception_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'created_at' => 'timestamp'],
        [
            'content_practice_targets_concept_fk' => p5Fk('content_version_concepts', ['content_version_id', 'learning_concept_id']),
            'content_practice_targets_kind_fk' => p5Fk('contents', ['content_id', 'content_kind'], ['id', 'kind']),
            'content_practice_targets_misconception_fk' => p5Fk('curriculum_version_misconceptions', ['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id']),
            'content_practice_targets_pin_fk' => p5Fk('content_versions', ['content_version_id', 'curriculum_version_id'], ['id', 'curriculum_version_id']),
            'content_practice_targets_version_fk' => p5Fk('content_versions', ['content_version_id', 'content_id'], ['id', 'content_id']),
        ],
        ['content_practice_targets_run_scope_unique' => ['content_version_id', 'learning_misconception_id']],
        [
            'content_practice_targets_concept_fk_index' => ['content_version_id', 'learning_concept_id'],
            'content_practice_targets_kind_fk_index' => ['content_id', 'content_kind'],
            'content_practice_targets_lookup_index' => ['learning_misconception_id', 'content_version_id'],
            'content_practice_targets_misconception_fk_index' => ['curriculum_version_id', 'learning_misconception_id', 'learning_concept_id'],
            'content_practice_targets_pin_fk_index' => ['content_version_id', 'curriculum_version_id'],
            'content_practice_targets_version_fk_index' => ['content_version_id', 'content_id'],
        ],
        ['kind'],
        ['content_version_id'],
    ],
    'L12' => ['learning_misconception_observations',
        ['id' => 'char(26)', 'student_user_id' => 'char(26)', 'institute_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'subject_id' => 'char(26)', 'learning_misconception_id' => 'char(26)', 'outcome' => 'varchar(8)', 'learning_run_id' => 'char(26)', 'content_version_id' => 'char(26)', 'learning_response_id' => 'char(26)', 'response_correct' => 'tinyint(1)', 'response_evidence' => 'tinyint(1)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'content_check_misconception_link_id' => 'char(26)', 'local_date' => 'date', 'occurred_at' => 'timestamp(6)'],
        [
            'learning_misconception_observations_link_fk' => p5Fk('content_check_misconception_links', ['content_check_misconception_link_id', 'content_check_question_id', 'learning_misconception_id'], ['id', 'content_check_question_id', 'learning_misconception_id']),
            'learning_misconception_observations_misconception_fk' => p5Fk('learning_misconceptions', ['learning_misconception_id', 'subject_id'], ['id', 'subject_id']),
            'learning_misconception_observations_profile_fk' => p5Fk('learning_profiles', ['student_user_id']),
            'learning_misconception_observations_question_fk' => p5Fk('content_check_questions', ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'], ['id', 'content_version_id', 'type', 'lineage_id']),
            'learning_misconception_observations_response_fk' => p5Fk('learning_responses', ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'question_lineage_id'], ['id', 'learning_run_id', 'student_user_id', 'is_correct', 'is_evidence', 'question_lineage_id']),
            'learning_misconception_observations_run_scope_fk' => p5Fk('learning_runs', ['learning_run_id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'], ['id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id']),
            'learning_misconception_observations_run_version_fk' => p5Fk('learning_runs', ['learning_run_id', 'student_user_id', 'content_version_id'], ['id', 'student_user_id', 'content_version_id']),
        ],
        ['learning_misconception_observations_response_unique' => ['learning_response_id', 'learning_misconception_id']],
        [
            'learning_misconception_observations_class_index' => ['institute_id', 'class_subject_id', 'local_date'],
            'learning_misconception_observations_guardian_index' => ['student_user_id', 'institute_id', 'local_date'],
            'learning_misconception_observations_link_fk_index' => ['content_check_misconception_link_id', 'content_check_question_id', 'learning_misconception_id'],
            'learning_misconception_observations_misconception_fk_index' => ['learning_misconception_id', 'subject_id'],
            'learning_misconception_observations_question_fk_index' => ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'],
            'learning_misconception_observations_response_fk_index' => ['learning_response_id', 'learning_run_id', 'student_user_id', 'response_correct', 'response_evidence', 'question_lineage_id'],
            'learning_misconception_observations_run_scope_fk_index' => ['learning_run_id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'],
            'learning_misconception_observations_run_version_fk_index' => ['learning_run_id', 'student_user_id', 'content_version_id'],
            'learning_misconception_observations_student_index' => ['student_user_id', 'learning_misconception_id', 'local_date'],
        ],
        ['evidence', 'outcome', 'outcome_answer', 'type'],
        ['id'],
    ],
    'A1' => ['assessments',
        ['id' => 'char(26)', 'institute_id' => 'char(26)', 'academic_session_id' => 'char(26)', 'session_class_id' => 'char(26)', 'class_section_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'academic_level_id' => 'char(26)', 'subject_id' => 'char(26)', 'instructor_assignment_id' => 'char(26)', 'created_by_membership_id' => 'char(26)', 'created_by_user_id' => 'char(26)', 'curriculum_id' => 'char(26)', 'curriculum_version_id' => 'char(26)', 'create_key' => 'char(36)', 'title' => 'varchar(80)', 'delivery' => 'varchar(8)', 'status' => 'varchar(12)', 'opens_on' => 'date null', 'closes_on' => 'date null', 'item_count' => 'tinyint unsigned', 'published_at' => 'timestamp null', 'published_by_user_id' => 'char(26) null', 'closed_at' => 'timestamp null', 'closed_by_user_id' => 'char(26) null', 'cancelled_at' => 'timestamp null', 'cancelled_by_user_id' => 'char(26) null', 'version' => 'int unsigned', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        [
            'assessments_assignment_fk' => p5Fk('instructor_assignments', ['instructor_assignment_id', 'class_section_id', 'class_subject_id', 'created_by_membership_id', 'created_by_user_id'], ['id', 'class_section_id', 'class_subject_id', 'membership_id', 'instructor_user_id']),
            'assessments_cancelled_by_fk' => p5Fk('users', ['cancelled_by_user_id'], ['id']),
            'assessments_class_subject_fk' => p5Fk('class_subjects', ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'], ['id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id']),
            'assessments_closed_by_fk' => p5Fk('users', ['closed_by_user_id'], ['id']),
            'assessments_curriculum_fk' => p5Fk('curricula', ['curriculum_id', 'academic_level_id', 'subject_id'], ['id', 'academic_level_id', 'subject_id']),
            'assessments_curriculum_version_fk' => p5Fk('curriculum_versions', ['curriculum_version_id', 'curriculum_id'], ['id', 'curriculum_id']),
            'assessments_published_by_fk' => p5Fk('users', ['published_by_user_id'], ['id']),
            'assessments_section_fk' => p5Fk('class_sections', ['class_section_id', 'session_class_id', 'academic_session_id', 'institute_id'], ['id', 'session_class_id', 'academic_session_id', 'institute_id']),
        ],
        [
            'assessments_create_key_unique' => ['instructor_assignment_id', 'create_key'],
            'assessments_item_scope_unique' => ['id', 'curriculum_id', 'delivery'],
            'assessments_take_scope_unique' => ['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'],
        ],
        [
            'assessments_assignment_fk_index' => ['instructor_assignment_id', 'class_section_id', 'class_subject_id', 'created_by_membership_id', 'created_by_user_id'],
            'assessments_cancelled_by_fk_index' => ['cancelled_by_user_id'],
            'assessments_class_index' => ['class_section_id', 'class_subject_id', 'status'],
            'assessments_class_subject_fk_index' => ['class_subject_id', 'session_class_id', 'academic_session_id', 'institute_id', 'academic_level_id', 'subject_id'],
            'assessments_closed_by_fk_index' => ['closed_by_user_id'],
            'assessments_curriculum_fk_index' => ['curriculum_id', 'academic_level_id', 'subject_id'],
            'assessments_curriculum_version_fk_index' => ['curriculum_version_id', 'curriculum_id'],
            'assessments_institute_index' => ['institute_id', 'academic_session_id', 'status'],
            'assessments_published_by_fk_index' => ['published_by_user_id'],
            'assessments_section_fk_index' => ['class_section_id', 'session_class_id', 'academic_session_id', 'institute_id'],
        ],
        ['cancelled', 'closed', 'delivery', 'items', 'published', 'status', 'title', 'uuid', 'version', 'window'],
        ['id'],
    ],
    'A2' => ['assessment_items',
        ['id' => 'char(26)', 'assessment_id' => 'char(26)', 'delivery' => 'varchar(8)', 'curriculum_id' => 'char(26)', 'position' => 'tinyint unsigned', 'content_id' => 'char(26)', 'content_anchor' => 'varchar(8)', 'content_kind' => 'varchar(16)', 'content_version_id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'learning_concept_id' => 'char(26)', 'created_at' => 'timestamp'],
        [
            'assessment_items_assessment_fk' => p5Fk('assessments', ['assessment_id', 'curriculum_id', 'delivery'], ['id', 'curriculum_id', 'delivery']),
            'assessment_items_concept_fk' => p5Fk('content_check_question_concepts', ['content_check_question_id', 'learning_concept_id']),
            'assessment_items_content_fk' => p5Fk('contents', ['content_id', 'curriculum_id', 'content_anchor'], ['id', 'curriculum_id', 'anchor']),
            'assessment_items_kind_fk' => p5Fk('contents', ['content_id', 'content_kind'], ['id', 'kind']),
            'assessment_items_question_fk' => p5Fk('content_check_questions', ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'], ['id', 'content_version_id', 'type', 'lineage_id']),
            'assessment_items_version_fk' => p5Fk('content_versions', ['content_version_id', 'content_id'], ['id', 'content_id']),
        ],
        [
            'assessment_items_answer_scope_unique' => ['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'],
            'assessment_items_lineage_unique' => ['assessment_id', 'question_lineage_id'],
            'assessment_items_position_unique' => ['assessment_id', 'position'],
        ],
        [
            'assessment_items_assessment_fk_index' => ['assessment_id', 'curriculum_id', 'delivery'],
            'assessment_items_concept_fk_index' => ['content_check_question_id', 'learning_concept_id'],
            'assessment_items_content_fk_index' => ['content_id', 'curriculum_id', 'content_anchor'],
            'assessment_items_kind_fk_index' => ['content_id', 'content_kind'],
            'assessment_items_question_fk_index' => ['content_check_question_id', 'content_version_id', 'question_type', 'question_lineage_id'],
            'assessment_items_version_fk_index' => ['content_version_id', 'content_id'],
        ],
        ['anchor', 'delivery', 'kind', 'paper', 'position', 'type'],
        ['id'],
    ],
    'A3' => ['assessment_attempts',
        ['id' => 'char(26)', 'assessment_id' => 'char(26)', 'delivery' => 'varchar(8)', 'institute_id' => 'char(26)', 'class_section_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'subject_id' => 'char(26)', 'student_user_id' => 'char(26)', 'student_enrollment_id' => 'char(26)', 'status' => 'varchar(12)', 'start_key' => 'char(36)', 'started_on' => 'date', 'started_at' => 'timestamp(6)', 'last_activity_at' => 'timestamp(6)', 'submitted_at' => 'timestamp(6) null', 'created_at' => 'timestamp(6) null', 'updated_at' => 'timestamp(6) null'],
        [
            'assessment_attempts_assessment_fk' => p5Fk('assessments', ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'], ['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery']),
            'assessment_attempts_enrollment_fk' => p5Fk('student_enrollments', ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'], ['id', 'student_user_id', 'institute_id', 'class_section_id']),
            'assessment_attempts_profile_fk' => p5Fk('learning_profiles', ['student_user_id']),
        ],
        [
            'assessment_attempts_answer_scope_unique' => ['id', 'assessment_id', 'student_user_id'],
            'assessment_attempts_start_key_unique' => ['student_user_id', 'start_key'],
            'assessment_attempts_student_unique' => ['assessment_id', 'student_user_id'],
        ],
        [
            'assessment_attempts_assessment_fk_index' => ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'],
            'assessment_attempts_enrollment_fk_index' => ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'],
            'assessment_attempts_student_index' => ['student_user_id', 'status', 'submitted_at'],
        ],
        ['delivery', 'status', 'submitted', 'uuid'],
        ['id'],
    ],
    'A4' => ['assessment_answers',
        ['id' => 'char(26)', 'assessment_attempt_id' => 'char(26)', 'assessment_id' => 'char(26)', 'student_user_id' => 'char(26)', 'assessment_item_id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'option_id' => 'char(26) null', 'number_value' => 'int null', 'arrangement' => 'varchar(16) null', 'is_correct' => 'tinyint(1)', 'request_key' => 'char(36)', 'answered_on' => 'date', 'occurred_at' => 'timestamp(6)'],
        [
            'assessment_answers_attempt_fk' => p5Fk('assessment_attempts', ['assessment_attempt_id', 'assessment_id', 'student_user_id'], ['id', 'assessment_id', 'student_user_id']),
            'assessment_answers_item_fk' => p5Fk('assessment_items', ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'], ['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id']),
            'assessment_answers_option_fk' => p5Fk('content_check_options', ['option_id', 'content_check_question_id', 'is_correct'], ['id', 'content_check_question_id', 'is_correct']),
        ],
        [
            'assessment_answers_item_unique' => ['assessment_attempt_id', 'assessment_item_id'],
            'assessment_answers_key_unique' => ['assessment_attempt_id', 'request_key'],
        ],
        [
            'assessment_answers_attempt_fk_index' => ['assessment_attempt_id', 'assessment_id', 'student_user_id'],
            'assessment_answers_item_fk_index' => ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'],
            'assessment_answers_option_fk_index' => ['option_id', 'content_check_question_id', 'is_correct'],
            'assessment_answers_student_index' => ['student_user_id', 'answered_on'],
        ],
        ['answer', 'arrangement', 'number_range', 'type', 'uuid'],
        ['id'],
    ],
    'A5' => ['assessment_paper_sheets',
        ['id' => 'char(26)', 'assessment_id' => 'char(26)', 'delivery' => 'varchar(8)', 'institute_id' => 'char(26)', 'class_section_id' => 'char(26)', 'class_subject_id' => 'char(26)', 'subject_id' => 'char(26)', 'student_enrollment_id' => 'char(26)', 'student_user_id' => 'char(26)', 'status' => 'varchar(8)', 'entered_by_membership_id' => 'char(26)', 'entered_by_user_id' => 'char(26)', 'version' => 'int unsigned', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        [
            'assessment_paper_sheets_assessment_fk' => p5Fk('assessments', ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'], ['id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery']),
            'assessment_paper_sheets_enrollment_fk' => p5Fk('student_enrollments', ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'], ['id', 'student_user_id', 'institute_id', 'class_section_id']),
            'assessment_paper_sheets_enterer_fk' => p5Fk('institute_memberships', ['entered_by_membership_id', 'institute_id', 'entered_by_user_id'], ['id', 'institute_id', 'user_id']),
        ],
        [
            'assessment_paper_sheets_mark_scope_unique' => ['id', 'assessment_id', 'status'],
            'assessment_paper_sheets_student_unique' => ['assessment_id', 'student_user_id'],
        ],
        [
            'assessment_paper_sheets_assessment_fk_index' => ['assessment_id', 'institute_id', 'class_section_id', 'class_subject_id', 'subject_id', 'delivery'],
            'assessment_paper_sheets_enrollment_fk_index' => ['student_enrollment_id', 'student_user_id', 'institute_id', 'class_section_id'],
            'assessment_paper_sheets_enterer_fk_index' => ['entered_by_membership_id', 'institute_id', 'entered_by_user_id'],
        ],
        ['delivery', 'status', 'version'],
        ['id'],
    ],
    'A6' => ['assessment_paper_marks',
        ['id' => 'char(26)', 'assessment_paper_sheet_id' => 'char(26)', 'sheet_status' => 'varchar(8)', 'assessment_id' => 'char(26)', 'assessment_item_id' => 'char(26)', 'content_check_question_id' => 'char(26)', 'question_type' => 'varchar(8)', 'question_lineage_id' => 'char(26)', 'option_id' => 'char(26) null', 'number_value' => 'int null', 'no_answer' => 'tinyint(1)', 'is_correct' => 'tinyint(1)', 'created_at' => 'timestamp'],
        [
            'assessment_paper_marks_item_fk' => p5Fk('assessment_items', ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'], ['id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id']),
            'assessment_paper_marks_option_fk' => p5Fk('content_check_options', ['option_id', 'content_check_question_id', 'is_correct'], ['id', 'content_check_question_id', 'is_correct']),
            'assessment_paper_marks_sheet_fk' => p5Fk('assessment_paper_sheets', ['assessment_paper_sheet_id', 'assessment_id', 'sheet_status'], ['id', 'assessment_id', 'status']),
        ],
        ['assessment_paper_marks_item_unique' => ['assessment_paper_sheet_id', 'assessment_item_id']],
        [
            'assessment_paper_marks_item_fk_index' => ['assessment_item_id', 'assessment_id', 'content_check_question_id', 'question_type', 'question_lineage_id'],
            'assessment_paper_marks_option_fk_index' => ['option_id', 'content_check_question_id', 'is_correct'],
            'assessment_paper_marks_sheet_fk_index' => ['assessment_paper_sheet_id', 'assessment_id', 'sheet_status'],
        ],
        ['no_answer_wrong', 'number_range', 'one_answer', 'shape', 'sheet_status', 'type'],
        ['id'],
    ],
]);

it('stores the registry key with a binary collation and the learner instants with microseconds', function () {
    $key = collect(Schema::getColumns('learning_misconceptions'))->firstWhere('name', 'key');

    expect($key['collation'])->toBe('utf8mb4_bin');

    foreach (['learning_misconception_observations', 'assessment_attempts', 'assessment_answers'] as $table) {
        foreach (p4Columns($table) as $column => $type) {
            if (str_starts_with($type, 'timestamp')) {
                expect($type)->toStartWith('timestamp(6)', "{$table}.{$column}");
            }
        }
    }
});

it('adds the Phase 5 keys and CHECKs to existing tables, replacing CHECKs wider first (M01, M02, M06, M09, M17)', function () {
    expect(p4Indexes('student_enrollments', true)['student_enrollments_section_scope_unique'])->toBe(['id', 'student_user_id', 'institute_id', 'class_section_id'])
        ->and(p4Indexes('instructor_assignments', true)['instructor_assignments_assessment_scope_unique'])->toBe(['id', 'class_section_id', 'class_subject_id', 'membership_id', 'instructor_user_id'])
        ->and(p4Indexes('contents', true)['contents_kind_scope_unique'])->toBe(['id', 'kind'])
        ->and(p4Indexes('learning_runs', true)['learning_runs_observation_scope_unique'])->toBe(['id', 'student_user_id', 'subject_id', 'institute_id', 'class_subject_id'])
        ->and(p4Indexes('learning_runs', false)['learning_runs_practice_day_index'])->toBe(['student_user_id', 'focus_misconception_id', 'started_on'])
        ->and(p4Columns('learning_runs')['focus_misconception_id'])->toBe('char(26) null')
        ->and(array_keys(p4Columns('learning_runs'))[array_search('focus_learning_concept_id', array_keys(p4Columns('learning_runs')), true) + 1])->toBe('focus_misconception_id')
        ->and(p4ConstraintNames('contents', 'CHECK'))->toBe(['contents_anchor_check', 'contents_kind_v2_check'])
        ->and(p4ConstraintNames('learning_runs', 'CHECK'))->toContain('learning_runs_kind_v2_check', 'learning_runs_practice_check')
        ->and(p4ConstraintNames('learning_runs', 'CHECK'))->not->toContain('learning_runs_kind_check')
        ->and(p4ConstraintNames('institute_feature_states', 'CHECK'))->toBe(['institute_feature_states_feature_key_v5_check', 'institute_feature_states_version_check']);

    // Each replacement adds the wider CHECK before it drops the narrower one, in one statement.
    foreach ([
        '2026_10_01_100006_widen_contents_for_practice_and_question_sets.php' => ['contents_kind_v2_check', 'contents_kind_check'],
        '2026_10_01_100009_add_practice_to_learning_runs.php' => ['learning_runs_kind_v2_check', 'learning_runs_kind_check'],
        '2026_10_01_100017_widen_institute_feature_states_feature_check_for_phase5.php' => ['institute_feature_states_feature_key_v5_check', 'institute_feature_states_feature_key_v4_check'],
    ] as $file => [$wider, $narrower]) {
        $up = (string) strstr((string) strstr((string) file_get_contents(database_path('migrations/'.$file)), 'public function up()'), 'public function down()', true);

        expect(strpos($up, "add constraint `{$wider}`"))->toBeInt()
            ->and(strpos($up, "drop check `{$narrower}`"))->toBeGreaterThan(strpos($up, "add constraint `{$wider}`"), $file)
            ->and(substr_count($up, 'DB::statement('))->toBe($file === '2026_10_01_100009_add_practice_to_learning_runs.php' ? 2 : 1);
    }

    $insert = fn (string $key) => DB::table('institute_feature_states')->insert([
        'id' => newUlid(), 'institute_id' => readyInstitute('01811119999', '099999')[0]->id, 'feature_key' => $key, 'enabled' => false, 'version' => 1,
        'changed_by_user_id' => $this->world['admin']->id, 'changed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    learningRefused(fn () => $insert('leaderboard'));
    expect(DB::table('institute_feature_states')->whereIn('feature_key', ['class_insights', 'assessments'])->where('institute_id', $this->world['institute']->id)->count())->toBe(2);
});

it('never lets a Phase 5 foreign key target a unique with a nullable column, and restricts every delete', function () {
    $checked = 0;

    foreach ([...P5_TABLES, 'learning_runs'] as $table) {
        foreach (p4ForeignKeys($table) as $name => [$parent, , $parentColumns]) {
            if ($table === 'learning_runs' && ! in_array($name, ['learning_runs_practice_target_fk', 'learning_runs_focus_misconception_fk'], true)) {
                continue;
            }

            $targets = array_filter([...p4Indexes($parent, true), 'PRIMARY' => p5PrimaryKey($parent)], fn (array $columns): bool => $columns === $parentColumns);
            $rule = DB::selectOne('select delete_rule as rule from information_schema.referential_constraints where constraint_schema = database() and constraint_name = ?', [$name]);

            expect($targets)->not->toBeEmpty("{$name} references no full unique key of {$parent}")
                ->and($rule->rule)->toBe('RESTRICT', $name);

            foreach ($parentColumns as $column) {
                expect(p4Columns($parent)[$column])->not->toContain(' null', "{$name} targets the nullable column {$parent}.{$column}")
                    ->and(p4Columns($parent)[$column])->not->toContain(' stored', "{$name} targets the generated column {$parent}.{$column}");
            }

            $checked++;
        }
    }

    // C1 2, C2 3, C3 1, T10 5, T11 5, L12 7, A1 8, A2 6, A3 3, A4 3, A5 3, A6 3, learning_runs 2.
    expect($checked)->toBe(51);
});

it('keeps every Phase 5 table, column, index, foreign key and CHECK name within 64 characters', function () {
    $placeholders = implode(', ', array_fill(0, count(P5_TABLES), '?'));
    $names = [
        ...P5_TABLES,
        ...collect(DB::select("select column_name as n from information_schema.columns where table_schema = database() and table_name in ({$placeholders})", P5_TABLES))->pluck('n')->all(),
        ...collect(DB::select("select index_name as n from information_schema.statistics where table_schema = database() and table_name in ({$placeholders})", P5_TABLES))->pluck('n')->all(),
        ...collect(DB::select("select constraint_name as n from information_schema.table_constraints where table_schema = database() and table_name in ({$placeholders})", P5_TABLES))->pluck('n')->all(),
        ...array_merge(...array_values(P5_EXISTING_TABLE_NAMES)),
    ];
    $existing = collect(P5_EXISTING_TABLE_NAMES)->flatMap(fn (array $expected, string $table) => [
        ...collect(DB::select('select index_name as n from information_schema.statistics where table_schema = database() and table_name = ?', [$table]))->pluck('n')->all(),
        ...collect(DB::select('select constraint_name as n from information_schema.table_constraints where table_schema = database() and table_name = ?', [$table]))->pluck('n')->all(),
    ])->unique()->all();
    $longest = collect($names)->sortByDesc(fn (string $name) => strlen($name))->first();

    foreach (array_merge(...array_values(P5_EXISTING_TABLE_NAMES)) as $name) {
        expect($existing)->toContain($name);
    }

    foreach ($names as $name) {
        expect(strlen((string) $name))->toBeLessThanOrEqual(64, (string) $name);
    }

    expect($longest)->toBe('learning_misconception_observations_misconception_fk_index')
        ->and(strlen($longest))->toBe(58);
});

it('proves the catalogue: registry keys, concepts of the same version and reviewed texts', function () {
    $version = $this->world['curriculumVersion'];
    $author = $this->world['author'];
    $outsider = learningConceptFor('p5_not_in_version', $author, 'bangla');
    $english = learningConceptFor('p5_english_idea', $author, 'english');
    $registry = fn (string $key, string $subject = 'bangla') => DB::table('learning_misconceptions')->insert([
        'id' => newUlid(), 'subject_id' => subjectId($subject), 'key' => $key, 'created_by_user_id' => $author->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    learningRefused(fn () => $registry('Upper_case'));
    learningRefused(fn () => $registry('x'));
    learningRefused(fn () => $registry('p5_m1'));
    $registry('p5_m1', 'english');

    // A misconception's concept is declared by the same version, and the registry key is of the version's subject.
    learningRefused(fn () => p5MisconceptionFor($version, $outsider, 'p5_outside', $author));
    learningRefused(fn () => p5MisconceptionFor($version, $english, 'p5_english', $author));
    learningRefused(fn () => p5MisconceptionFor($version, $this->first, 'p5_m1', $author));
    learningRefused(fn () => p5MisconceptionFor($version, $this->first, 'p5_positioned', $author, 1));
    learningRefused(fn () => p5MisconceptionFor($version, $this->first, 'p5_far', $author, 301));

    $text = fn (array $state) => DB::table('curriculum_misconception_translations')->insert([
        'curriculum_version_misconception_id' => $this->catalogue['m1']->id, 'locale' => 'en', 'created_at' => now(), 'updated_at' => now(), ...$state,
    ]);

    learningRefused(fn () => $text([]));
    learningRefused(fn () => $text(['title' => '']));
    learningRefused(fn () => $text(['locale' => 'fr', 'title' => 'Title']));
    learningRefused(fn () => $text(['learner_title' => str_repeat('a', 81)]));
    $text(['guardian_tip' => 'Practise at home.']);

    expect(DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $version->id)->count())->toBe(3)
        ->and(DB::table('curriculum_misconception_translations')->where('curriculum_version_misconception_id', $this->catalogue['m1']->id)->count())->toBe(2);
});

it('lets a link sit only on a wrong option or a number of its own question and version, naming a misconception of the pin', function () {
    $world = $this->world;
    $version = $world['version'];
    $choice = checkQuestionFor($version, 'choice', 1, $this->first);
    $right = checkOptionFor($choice, 1, true);
    $wrong = checkOptionFor($choice, 2);
    $other = checkOptionFor($choice, 3);
    $number = checkQuestionFor($version, 'number', 2, $this->first);
    $order = checkQuestionFor($version, 'order', 3, $this->first);
    $m1 = $this->catalogue['m1'];
    $elsewhere = curriculumVersionFor($world['curriculum'], $world['author']);
    versionConceptFor($elsewhere, $this->first);
    $unpinned = p5MisconceptionFor($elsewhere, $this->first, 'p5_other_edition_only', $world['author']);

    // A correct option can never carry a misconception (the option key includes is_correct = false).
    learningRefused(fn () => p5LinkFor($choice, $m1, $right));
    learningRefused(fn () => p5LinkFor($choice, $m1, $right, null, ['option_correct' => false]));
    // The misconception must be declared in the curriculum version the content version pins.
    learningRefused(fn () => p5LinkFor($choice, $unpinned, $wrong));
    learningRefused(fn () => p5LinkFor($choice, $m1, $wrong, null, ['curriculum_version_id' => $elsewhere->id]));
    // Shapes: a number on a choice question, an option on a number question, a link on an order question.
    learningRefused(fn () => p5LinkFor($choice, $m1, null, 7));
    learningRefused(fn () => p5LinkFor($choice, $m1, $wrong, 7));
    learningRefused(fn () => p5LinkFor($number, $m1, $wrong));
    learningRefused(fn () => p5LinkFor($number, $m1, null, 100000));
    learningRefused(fn () => p5LinkFor($order, $m1));
    learningRefused(fn () => p5LinkFor($choice, $m1, $wrong, null, ['question_type' => 'blank']));
    learningRefused(fn () => p5LinkFor($choice, $m1, $wrong, null, ['content_version_id' => p5QuestionSetFor($world)['version']->id]));

    p5LinkFor($choice, $m1, $wrong);
    p5LinkFor($choice, $this->catalogue['m2'], $other);
    p5LinkFor($number, $m1, null, 7);
    p5LinkFor($number, $m1, null, -7);
    // One misconception per option; a wrong number once per question.
    learningRefused(fn () => p5LinkFor($choice, $this->catalogue['m2'], $wrong));
    learningRefused(fn () => p5LinkFor($number, $this->catalogue['m2'], null, 7));

    expect(DB::table('content_check_misconception_links')->count())->toBe(4);

    // An option that is linked cannot become correct: the link holds its key (C9: links are
    // detached before option writes).
    DB::table('content_check_options')->where('id', $right->id)->update(['is_correct' => false]);
    learningRefused(fn () => DB::table('content_check_options')->where('id', $wrong->id)->update(['is_correct' => true]));
    DB::table('content_check_misconception_links')->where('content_check_option_id', $wrong->id)->delete();
    DB::table('content_check_options')->where('id', $wrong->id)->update(['is_correct' => true]);
});

it('lets only a practice content target one misconception declared in its pin, under a concept the version declares', function () {
    $world = $this->world;
    $m1 = $this->catalogue['m1'];
    $m3 = $this->catalogue['m3'];
    $practice = contentFor($world['curriculum'], $world['author'], ContentAnchor::Topic, ContentKind::Practice);
    $version = contentVersionFor($practice, $world['curriculumVersion'], $world['author'], $world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $world['reviewer']);
    contentConceptFor($version, $this->first);

    // A lesson (or a question set) never has a target.
    learningRefused(fn () => p5PracticeTargetFor($world['version'], $m1));
    learningRefused(fn () => p5PracticeTargetFor($world['version'], $m1, ['content_kind' => 'practice']));
    // The practice version must declare the target's concept, and the concept is the target's own.
    learningRefused(fn () => p5PracticeTargetFor($version, $m3));
    learningRefused(fn () => p5PracticeTargetFor($version, $m1, ['learning_concept_id' => $this->second->id]));

    p5PracticeTargetFor($version, $m1);
    learningRefused(fn () => p5PracticeTargetFor($version, $this->catalogue['m2']));

    expect(DB::table('content_practice_targets')->where('content_version_id', $version->id)->value('learning_misconception_id'))->toBe($m1->learning_misconception_id);
});

it('proves a practice run: a full, walk-less, one-round run of a practice version targeting its misconception, declared by its curriculum version', function () {
    $world = $this->world;
    $m1 = $this->catalogue['m1'];
    $version = p5PracticeVersionFor($world, $m1);
    $otherVersion = p5PracticeVersionFor($world, $this->catalogue['m2']);
    $practice = fn (array $state = []) => DB::table('learning_runs')->insert(learningRunRow($world, [
        'kind' => 'practice', 'content_id' => $version->content_id, 'content_version_id' => $version->id, 'focus_learning_concept_id' => $this->first->id,
        'focus_misconception_id' => $m1->learning_misconception_id, 'max_rounds' => 1, ...$state,
    ]));

    learningRefused(fn () => $practice(['focus_misconception_id' => null]));
    learningRefused(fn () => DB::table('learning_runs')->insert(learningRunRow($world, ['focus_misconception_id' => $m1->learning_misconception_id])));
    learningRefused(fn () => $practice(['focus_misconception_id' => $this->catalogue['m2']->learning_misconception_id]));
    learningRefused(fn () => $practice(['content_id' => $otherVersion->content_id, 'content_version_id' => $otherVersion->id]));
    learningRefused(fn () => $practice(['mode' => 'check_only', 'current_variant' => null, 'variants_seen_mask' => 0, 'status' => 'checking', 'round_number' => 1]));
    learningRefused(fn () => $practice(['max_rounds' => 2]));
    learningRefused(fn () => $practice(['learning_remediation_id' => remediationFor($world)->id]));

    $practice();

    expect(DB::table('learning_runs')->where('kind', 'practice')->value('open_target'))->toBe('lesson:'.$version->content_id)
        ->and(DB::table('learning_runs')->where('kind', 'practice')->value('focus_misconception_id'))->toBe($m1->learning_misconception_id);
});

it('proves an observation: an evidence answer of the same run and student, its run\'s scope, the answered question and a link of that question', function () {
    $world = $this->world;
    $m1 = $this->catalogue['m1'];
    $version = $world['version'];
    $choice = checkQuestionFor($version, 'choice', 1, $this->first);
    $right = checkOptionFor($choice, 1, true);
    $wrong = checkOptionFor($choice, 2);
    $number = checkQuestionFor($version, 'number', 2, $this->first);
    $link = p5LinkFor($choice, $m1, $wrong);
    $numberLink = p5LinkFor($number, $m1, null, 7);
    $run = learningRunFor($world, ['status' => 'checking', 'round_number' => 1]);
    $hit = responseFor(runQuestionFor($run, $choice, 1, 1), ['option_id' => $wrong->id, 'is_correct' => false]);
    $clean = responseFor(runQuestionFor($run, $number, 1, 2));
    $ended = learningRunFor($world, ['status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()]);
    $repeat = responseFor(runQuestionFor($ended, $choice, 1, 1), ['option_id' => $right->id, 'is_evidence' => false]);
    $classmate = p5Child($world, 1);
    $otherRun = learningRunFor($classmate, ['status' => 'checking', 'round_number' => 1]);

    // Not an evidence answer; `clean` on a wrong answer and `hit` on a right one; another question's link.
    learningRefused(fn () => p5ObservationFor($repeat, $link));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['outcome' => 'clean']));
    learningRefused(fn () => p5ObservationFor($clean, $numberLink, ['outcome' => 'hit']));
    learningRefused(fn () => p5ObservationFor($hit, $numberLink));
    // The run's institute, class subject and subject; the run's version; another student's run.
    learningRefused(fn () => p5ObservationFor($hit, $link, ['class_subject_id' => classSubjectFor($world['class'], $world['admin'], 'english')->id]));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['institute_id' => readyInstitute('01811117777', '077777')[0]->id]));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['learning_run_id' => $otherRun->id]));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['content_version_id' => p5QuestionSetFor($world)['version']->id]));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['learning_misconception_id' => $this->catalogue['m2']->learning_misconception_id]));
    learningRefused(fn () => p5ObservationFor($hit, $link, ['question_type' => 'match']));

    p5ObservationFor($hit, $link);
    p5ObservationFor($clean, $numberLink);
    // One row per (answer, misconception).
    learningRefused(fn () => p5ObservationFor($hit, $link));

    expect(DB::table('learning_misconception_observations')->orderBy('outcome')->pluck('outcome')->all())->toBe(['clean', 'hit']);
});

it('proves an assessment\'s section, class subject, assignment, curriculum and lifecycle columns', function () {
    $world = $this->world;
    $otherSection = sectionFor($world['class'], $world['admin'], 'খ');
    $english = classSubjectFor($world['class'], $world['admin'], 'english');
    [$teacher, $teacherMembership] = instructorMember($world['institute'], '01977777733');
    $insert = fn (array $state) => DB::table('assessments')->insert(p5AssessmentRow($world, $state));
    $published = ['status' => 'published', 'opens_on' => '2026-10-02', 'closes_on' => '2026-10-05', 'published_at' => now(), 'published_by_user_id' => $world['instructor']->id, 'item_count' => 3];

    // The creator held an assignment of exactly this section and class subject through this membership.
    learningRefused(fn () => $insert(['class_section_id' => $otherSection->id]));
    learningRefused(fn () => $insert(['class_subject_id' => $english->id, 'subject_id' => $english->subject_id]));
    learningRefused(fn () => $insert(['created_by_membership_id' => $teacherMembership->id, 'created_by_user_id' => $teacher->id]));
    learningRefused(fn () => $insert(['curriculum_version_id' => publishedOutline(curriculumFor($world['author'], 'english'), $world['author'], $world['reviewer'], 'p5en')['version']->id]));
    // Lifecycle columns.
    learningRefused(fn () => $insert(['delivery' => 'oral']));
    learningRefused(fn () => $insert(['status' => 'archived']));
    learningRefused(fn () => $insert(['title' => '']));
    learningRefused(fn () => $insert(['create_key' => 'NOT-A-UUID']));
    learningRefused(fn () => $insert(['opens_on' => '2026-10-02']));
    learningRefused(fn () => $insert([...$published, 'closes_on' => '2026-10-01']));
    learningRefused(fn () => $insert([...$published, 'closes_on' => '2026-11-02']));
    learningRefused(fn () => $insert([...$published, 'opens_on' => null, 'closes_on' => null]));
    learningRefused(fn () => $insert([...$published, 'item_count' => 2]));
    learningRefused(fn () => $insert(['item_count' => 21]));
    learningRefused(fn () => $insert([...$published, 'published_by_user_id' => null]));
    learningRefused(fn () => $insert(['published_at' => now(), 'published_by_user_id' => $world['instructor']->id]));
    learningRefused(fn () => $insert([...$published, 'status' => 'closed']));
    learningRefused(fn () => $insert(['status' => 'cancelled']));
    learningRefused(fn () => $insert(['version' => 0]));

    $insert($published);
    $insert([...$published, 'create_key' => learningKey(), 'status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $world['instructor']->id]);
    $insert(['create_key' => learningKey(), 'opens_on' => '2026-10-02', 'closes_on' => '2026-10-02']);
    // A cancelled assessment keeps its publisher when it was published (C6), never one without the other.
    $insert([...$published, 'create_key' => learningKey(), 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $world['instructor']->id]);
    $insert(['create_key' => learningKey(), 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $world['instructor']->id]);
    learningRefused(fn () => $insert([...$published, 'create_key' => learningKey(), 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $world['instructor']->id, 'published_by_user_id' => null]));
    learningRefused(fn () => $insert(['create_key' => learningKey(), 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $world['instructor']->id, 'published_at' => now()]));
    // One assessment per assignment and create key.
    learningRefused(fn () => $insert(['create_key' => DB::table('assessments')->value('create_key')]));

    expect(DB::table('assessments')->count())->toBe(5);
});

it('lets an assessment use only bank questions of its curriculum, a paper one only markable types, and a lineage once', function () {
    $world = $this->world;
    $bank = p5QuestionSetFor($world, ['choice', 'number', 'match', 'blank']);
    [$choice, $number, $match, $blank] = $bank['questions'];
    $inApp = p5AssessmentFor($world);
    $paper = p5AssessmentFor($world, ['create_key' => learningKey(), 'delivery' => 'paper']);
    $lesson = checkQuestionFor($world['version'], 'choice', 1, $this->first);
    $englishOutline = publishedOutline(curriculumFor($world['author'], 'english'), $world['author'], $world['reviewer'], 'p5en');
    $englishWorld = [...$world, 'curriculum' => $englishOutline['version']->curriculum, 'curriculumVersion' => $englishOutline['version'], 'outline' => $englishOutline];
    $englishBank = p5QuestionSetFor($englishWorld, ['choice'], $englishOutline['concepts']['first']);

    learningRefused(fn () => p5ItemFor($inApp, $lesson));
    learningRefused(fn () => p5ItemFor($inApp, $lesson, 1, ['content_kind' => 'question_set']));
    learningRefused(fn () => p5ItemFor($paper, $match));
    learningRefused(fn () => p5ItemFor($inApp, $englishBank['questions'][0]));
    learningRefused(fn () => p5ItemFor($inApp, $choice, 21));
    learningRefused(fn () => p5ItemFor($inApp, $choice, 1, ['question_type' => 'blank']));
    learningRefused(fn () => p5ItemFor($inApp, $choice, 1, ['learning_concept_id' => $this->second->id]));
    learningRefused(fn () => p5ItemFor($inApp, $choice, 1, ['delivery' => 'paper']));

    p5ItemFor($inApp, $choice, 1);
    p5ItemFor($inApp, $match, 2);
    p5ItemFor($paper, $choice, 1);
    p5ItemFor($paper, $number, 2);
    p5ItemFor($paper, $blank, 3);
    learningRefused(fn () => p5ItemFor($inApp, $choice, 3));
    learningRefused(fn () => p5ItemFor($inApp, $number, 2));

    expect(DB::table('assessment_items')->count())->toBe(5);
});

it('proves an in-app attempt and its answers: the child\'s own, in the assessment\'s section, one final answer per item', function () {
    $world = $this->world;
    $bank = p5QuestionSetFor($world, ['choice', 'number', 'order']);
    [$choice, $number, $order] = $bank['questions'];
    $assessment = p5AssessmentFor($world, ['status' => 'published']);
    $paper = p5AssessmentFor($world, ['create_key' => learningKey(), 'delivery' => 'paper', 'status' => 'published']);
    $items = [p5ItemFor($assessment, $choice, 1), p5ItemFor($assessment, $number, 2), p5ItemFor($assessment, $order, 3)];
    $otherSection = sectionFor($world['class'], $world['admin'], 'খ');
    $outsider = studentMemberOf($world['institute'], 'sp5outsider');
    $outsiderEnrollment = enrollmentFor($otherSection, membershipOf($outsider, $world['institute']), $world['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($outsider);

    learningRefused(fn () => p5AttemptFor($paper, $world['enrollment']));
    learningRefused(fn () => p5AttemptFor($assessment, $outsiderEnrollment));
    learningRefused(fn () => p5AttemptFor($assessment, $world['enrollment'], ['student_user_id' => $world['students'][1]->id]));
    learningRefused(fn () => p5AttemptFor($assessment, $world['enrollment'], ['status' => 'submitted']));
    learningRefused(fn () => p5AttemptFor($assessment, $world['enrollment'], ['start_key' => 'x']));

    $attempt = p5AttemptFor($assessment, $world['enrollment']);
    learningRefused(fn () => p5AttemptFor($assessment, $world['enrollment']));
    $classmate = p5AttemptFor($assessment, $world['enrollments'][1]);
    $wrong = DB::table('content_check_options')->where('content_check_question_id', $choice->id)->where('is_correct', false)->value('id');

    // A choice answer's correctness equals the option's; the shapes are the Phase 4 answer shapes.
    learningRefused(fn () => p5AnswerFor($attempt, $items[0], ['option_id' => $wrong]));
    learningRefused(fn () => p5AnswerFor($attempt, $items[0], ['is_correct' => false]));
    learningRefused(fn () => p5AnswerFor($attempt, $items[1], ['number_value' => null]));
    learningRefused(fn () => p5AnswerFor($attempt, $items[2], ['arrangement' => '1,2']));
    learningRefused(fn () => p5AnswerFor($attempt, $items[0], ['student_user_id' => $world['students'][1]->id]));
    learningRefused(fn () => p5AnswerFor($attempt, $items[0], ['assessment_id' => $paper->id]));
    learningRefused(fn () => p5AnswerFor($attempt, $items[0], ['question_lineage_id' => $number->lineage_id]));

    p5AnswerFor($attempt, $items[0], ['option_id' => $wrong, 'is_correct' => false]);
    p5AnswerFor($attempt, $items[1], ['number_value' => 5, 'is_correct' => false]);
    p5AnswerFor($attempt, $items[2]);
    p5AnswerFor($classmate, $items[0]);
    learningRefused(fn () => p5AnswerFor($attempt, $items[0]));

    expect(DB::table('assessment_answers')->where('assessment_attempt_id', $attempt->id)->count())->toBe(3);
});

it('proves paper sheets and marks: a paper check of the section, marks only on an entered sheet, one answer shape each', function () {
    $world = $this->world;
    $bank = p5QuestionSetFor($world, ['choice', 'number', 'blank']);
    [$choice, $number, $blank] = $bank['questions'];
    $paper = p5AssessmentFor($world, ['delivery' => 'paper', 'status' => 'published']);
    $inApp = p5AssessmentFor($world, ['create_key' => learningKey(), 'status' => 'published']);
    $items = [p5ItemFor($paper, $choice, 1), p5ItemFor($paper, $number, 2), p5ItemFor($paper, $blank, 3)];
    [$outsiderTeacher, $outsiderMembership] = instructorMember(readyInstitute('01811116666', '066666')[0], '01977777722');

    learningRefused(fn () => p5SheetFor($world, $inApp, $world['enrollment']));
    learningRefused(fn () => p5SheetFor($world, $paper, $world['enrollment'], ['status' => 'late']));
    learningRefused(fn () => p5SheetFor($world, $paper, $world['enrollment'], ['entered_by_membership_id' => $outsiderMembership->id, 'entered_by_user_id' => $outsiderTeacher->id]));

    $sheet = p5SheetFor($world, $paper, $world['enrollment']);
    $absent = p5SheetFor($world, $paper, $world['enrollments'][1], ['status' => 'absent']);
    learningRefused(fn () => p5SheetFor($world, $paper, $world['enrollment']));
    $wrong = DB::table('content_check_options')->where('content_check_question_id', $choice->id)->where('is_correct', false)->value('id');

    // Marks exist only on an entered sheet.
    learningRefused(fn () => p5MarkFor($absent, $items[0]));
    learningRefused(fn () => p5MarkFor($absent, $items[0], ['sheet_status' => 'absent']));
    // One answer shape, a letter's correctness equals the option's, no answer is wrong.
    learningRefused(fn () => p5MarkFor($sheet, $items[0], ['option_id' => $wrong]));
    learningRefused(fn () => p5MarkFor($sheet, $items[0], ['option_id' => null]));
    learningRefused(fn () => p5MarkFor($sheet, $items[0], ['no_answer' => true]));
    learningRefused(fn () => p5MarkFor($sheet, $items[1], ['number_value' => null, 'no_answer' => true, 'is_correct' => true]));
    learningRefused(fn () => p5MarkFor($sheet, $items[1], ['option_id' => $wrong, 'number_value' => null, 'is_correct' => false]));
    learningRefused(fn () => p5MarkFor($sheet, $items[1], ['number_value' => 123456]));

    p5MarkFor($sheet, $items[0], ['option_id' => $wrong, 'is_correct' => false]);
    p5MarkFor($sheet, $items[1], ['number_value' => null, 'no_answer' => true, 'is_correct' => false]);
    p5MarkFor($sheet, $items[2]);
    learningRefused(fn () => p5MarkFor($sheet, $items[2]));

    // A sheet with marks cannot become absent (the marks hold its key); an empty one can flip.
    learningRefused(fn () => DB::table('assessment_paper_sheets')->where('id', $sheet->id)->update(['status' => 'absent']));
    DB::table('assessment_paper_sheets')->where('id', $absent->id)->update(['status' => 'entered']);

    expect(DB::table('assessment_paper_marks')->where('assessment_paper_sheet_id', $sheet->id)->count())->toBe(3)
        ->and(DB::table('assessment_paper_sheets')->where('id', $sheet->id)->value('status'))->toBe('entered');
});

it('erases one child\'s Phase 5 rows children-first in the reserved order without touching another child\'s rows', function () {
    $world = $this->world;
    $m1 = $this->catalogue['m1'];
    $choice = checkQuestionFor($world['version'], 'choice', 1, $this->first);
    checkOptionFor($choice, 1, true);
    $wrong = checkOptionFor($choice, 2);
    $link = p5LinkFor($choice, $m1, $wrong);
    $bank = p5QuestionSetFor($world);
    $inApp = p5AssessmentFor($world, ['status' => 'published']);
    $paper = p5AssessmentFor($world, ['create_key' => learningKey(), 'delivery' => 'paper', 'status' => 'published']);
    $inAppItem = p5ItemFor($inApp, $bank['questions'][0]);
    $paperItem = p5ItemFor($paper, $bank['questions'][0]);
    $scripted = function (array $child) use ($choice, $link, $inApp, $paper, $inAppItem, $paperItem, $world) {
        $run = learningRunFor($child, ['status' => 'checking', 'round_number' => 1]);
        p5ObservationFor(responseFor(runQuestionFor($run, $choice)), $link);
        p5AnswerFor(p5AttemptFor($inApp, $child['enrollment']), $inAppItem);
        p5MarkFor(p5SheetFor($world, $paper, $child['enrollment']), $paperItem);
    };

    $scripted(p5Child($world, 0));
    $scripted(p5Child($world, 1));
    $student = $world['students'][0]->id;
    $classmate = $world['students'][1]->id;
    $learner = ['learning_misconception_observations', 'learning_responses', 'learning_run_questions', 'learning_runs', 'assessment_answers', 'assessment_attempts', 'learning_profiles'];
    $paperChain = ['assessment_paper_marks', 'assessment_paper_sheets'];
    $count = fn (string $table, string $studentId) => $table === 'assessment_paper_marks'
        ? DB::table('assessment_paper_marks as m')->join('assessment_paper_sheets as s', 's.id', '=', 'm.assessment_paper_sheet_id')->where('s.student_user_id', $studentId)->count()
        : DB::table($table)->where('student_user_id', $studentId)->count();

    foreach ([...$learner, ...$paperChain] as $table) {
        expect($count($table, $student))->toBeGreaterThan(0, $table);
    }

    // Out of order, the restrict keys refuse: an attempt still has its answers, a response its observation.
    learningRefused(fn () => DB::table('assessment_attempts')->where('student_user_id', $student)->delete());
    learningRefused(fn () => DB::table('learning_responses')->where('student_user_id', $student)->delete());

    DB::transaction(function () use ($student) {
        DB::table('learning_profiles')->where('student_user_id', $student)->lockForUpdate()->first();

        foreach (['learning_misconception_observations', 'learning_badge_awards', 'learning_star_events', 'learning_remediation_steps', 'learning_concept_mastery', 'learning_concept_evidence',
            'learning_confusions', 'learning_responses', 'learning_run_questions', 'learning_runs', 'learning_remediations', 'assessment_answers', 'assessment_attempts', 'learning_profiles'] as $table) {
            DB::table($table)->where('student_user_id', $student)->delete();
        }
    });

    // The paper chain is erased in a separate institute-chain transaction.
    DB::transaction(function () use ($student) {
        $sheets = DB::table('assessment_paper_sheets')->where('student_user_id', $student)->lockForUpdate()->pluck('id');
        DB::table('assessment_paper_marks')->whereIn('assessment_paper_sheet_id', $sheets)->delete();
        DB::table('assessment_paper_sheets')->whereIn('id', $sheets)->delete();
    });

    foreach ([...$learner, ...$paperChain] as $table) {
        expect($count($table, $student))->toBe(0, $table)
            ->and($count($table, $classmate))->toBeGreaterThan(0, $table);
    }
});

it('empties every data table in the committed test data list, children first', function () {
    $tables = (new ReflectionClassConstant(CommittedTestData::class, 'COMMITTED_DATA_TABLES'))->getValue();
    $kept = ['migrations', 'roles', 'permissions', 'role_permissions', 'academic_levels', 'subjects', 'academic_level_subjects'];
    $all = collect(DB::select('select table_name as name from information_schema.tables where table_schema = database()'))->pluck('name')->all();
    $position = array_flip($tables);

    expect(collect($tables)->sort()->values()->all())->toBe(collect($all)->diff($kept)->sort()->values()->all())
        ->and($position['learning_misconception_observations'])->toBeLessThan($position['learning_responses'])
        ->and($position['assessment_answers'])->toBeLessThan($position['assessment_attempts'])
        ->and($position['assessment_items'])->toBeLessThan($position['assessments'])
        ->and($position['learning_runs'])->toBeLessThan($position['content_practice_targets'])
        ->and($position['content_check_misconception_links'])->toBeLessThan($position['content_slide_translations'])
        ->and($position['learning_misconceptions'])->toBeLessThan($position['curriculum_version_events']);
});

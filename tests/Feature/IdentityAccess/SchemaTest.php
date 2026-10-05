<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function tableNames(): array
{
    // The application user can see both of its databases; only the test database counts here.
    return collect(Schema::getTables())
        ->where('schema', DB::connection()->getDatabaseName())
        ->pluck('name')
        ->sort()
        ->values()
        ->all();
}

it('creates only the approved Phase 1C, 1D, 2, 3, 4 and 5 tables', function () {
    expect(tableNames())->toBe([
        'academic_level_subjects', 'academic_levels', 'academic_sessions', 'account_role_assignments', 'assessment_answers', 'assessment_attempts', 'assessment_items',
        'assessment_paper_marks', 'assessment_paper_sheets', 'assessments', 'audit_logs', 'class_sections', 'class_subjects',
        'content_block_translations', 'content_blocks', 'content_check_item_translations', 'content_check_items', 'content_check_misconception_links', 'content_check_option_translations',
        'content_check_options', 'content_check_question_concepts', 'content_check_question_translations', 'content_check_questions', 'content_practice_targets', 'content_slide_translations',
        'content_slides', 'content_version_concepts', 'content_version_events', 'content_version_translations', 'content_versions', 'contents',
        'curricula', 'curriculum_chapter_translations', 'curriculum_chapters', 'curriculum_concept_prerequisites', 'curriculum_exercises', 'curriculum_misconception_translations', 'curriculum_topic_concepts',
        'curriculum_topic_translations', 'curriculum_topics', 'curriculum_version_concept_translations', 'curriculum_version_concepts', 'curriculum_version_events',
        'curriculum_version_misconceptions', 'curriculum_version_translations', 'curriculum_versions',
        'guardian_student_links', 'institute_application_documents',
        'institute_application_status_histories', 'institute_applications', 'institute_feature_states', 'institute_membership_roles', 'institute_memberships',
        'institutes', 'instructor_application_status_histories', 'instructor_applications', 'instructor_assignments', 'learning_badge_awards', 'learning_concept_evidence',
        'learning_concept_mastery', 'learning_concepts', 'learning_confusions', 'learning_misconception_observations', 'learning_misconceptions', 'learning_profiles', 'learning_remediation_steps', 'learning_remediations',
        'learning_responses', 'learning_run_questions', 'learning_runs', 'learning_star_events', 'login_histories', 'media_assets',
        'membership_permission_grants', 'migrations', 'permissions',
        'personal_access_tokens', 'platform_role_assignments', 'role_permissions', 'roles', 'session_classes', 'sessions',
        'student_application_status_histories', 'student_applications', 'student_enrollment_events', 'student_enrollments', 'subjects', 'user_identities', 'users',
    ]);
});

it('declares the student application and guardian link check constraints', function () {
    $constraints = collect(DB::select(
        'select constraint_name as name from information_schema.table_constraints where table_schema = database() and constraint_type = ? and table_name in (?, ?, ?) order by constraint_name',
        ['CHECK', 'guardian_student_links', 'student_applications', 'institute_feature_states'],
    ))->pluck('name')->all();

    expect($constraints)->toBe([
        'guardian_links_origin_check', 'guardian_links_relationship_check', 'guardian_links_status_check', 'guardian_links_target_check',
        'institute_feature_states_feature_key_v5_check', 'institute_feature_states_version_check',
        'student_applications_relationship_check', 'student_applications_status_check',
    ]);
});

it('has no OTP, password-reset, cache or queue tables and no role column on users', function () {
    foreach (['otp_challenges', 'password_reset_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    expect(Schema::hasColumn('users', 'role'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'email'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'remember_token'))->toBeFalse();
});

it('uses ULID keys for users and every reference to a user', function () {
    expect(Schema::getColumnType('users', 'id'))->toBe('char');

    foreach (['user_identities' => 'user_id', 'sessions' => 'user_id', 'login_histories' => 'user_id', 'personal_access_tokens' => 'tokenable_id'] as $table => $column) {
        expect(Schema::getColumnType($table, $column))->toBe('char');
    }

    // Sanctum keeps its own bigint primary key for package compatibility.
    expect(Schema::getColumnType('personal_access_tokens', 'id'))->toBe('bigint');
});

it('stores identifiers with a binary collation and platform-wide uniqueness', function () {
    $identifier = collect(Schema::getColumns('user_identities'))->firstWhere('name', 'identifier');
    $unique = collect(Schema::getIndexes('user_identities'))->first(fn (array $index) => $index['unique'] && $index['columns'] === ['type', 'identifier']);

    expect($identifier['collation'])->toBe('utf8mb4_bin')
        ->and($unique)->not->toBeNull();
});

it('has the approved account fields with safe defaults', function () {
    $columns = collect(Schema::getColumns('users'))->keyBy('name');

    expect($columns->keys()->sort()->values()->all())->toBe([
        'created_at', 'display_name', 'id', 'last_login_at', 'locale', 'must_change_password', 'password',
        'password_changed_at', 'status', 'temporary_password_expires_at', 'updated_at',
    ])
        ->and($columns['password']['nullable'])->toBeTrue()
        ->and($columns['status']['type_name'])->toBe('varchar');
});

it('stores only justified login-history fields', function () {
    expect(collect(Schema::getColumns('login_histories'))->pluck('name')->sort()->values()->all())->toBe([
        'channel', 'device_name', 'failure_reason', 'id', 'identifier_type', 'ip_address', 'occurred_at', 'result', 'user_agent', 'user_id',
    ]);
});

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

it('creates only the approved Phase 1C, 1D-A and 1D-B tables', function () {
    expect(tableNames())->toBe([
        'audit_logs', 'institute_application_documents', 'institute_application_status_histories', 'institute_applications',
        'institute_membership_roles', 'institute_memberships', 'institutes', 'instructor_application_status_histories',
        'instructor_applications', 'login_histories', 'migrations', 'permissions',
        'personal_access_tokens', 'platform_role_assignments', 'role_permissions', 'roles', 'sessions', 'user_identities', 'users',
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

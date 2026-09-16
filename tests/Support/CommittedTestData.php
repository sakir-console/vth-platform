<?php

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * For tests whose data must be committed so that a second database
 * connection can see and lock it (concurrency tests). Instead of wrapping the
 * test in a transaction, every data table is emptied before and after each
 * test; the migrations table and the access catalog are kept.
 *
 * Tests\TestCase refuses this trait unless the connection is the dedicated
 * test database, exactly like RefreshDatabase.
 */
trait CommittedTestData
{
    /**
     * Data tables, children before parents.
     *
     * @var list<string>
     */
    private const COMMITTED_DATA_TABLES = [
        'audit_logs',
        'login_histories',
        'personal_access_tokens',
        'sessions',
        'guardian_student_links',
        'instructor_assignments',
        'student_enrollment_events',
        'student_enrollments',
        'class_subjects',
        'class_sections',
        'session_classes',
        'academic_sessions',
        'student_application_status_histories',
        'student_applications',
        'instructor_application_status_histories',
        'instructor_applications',
        'membership_permission_grants',
        'institute_membership_roles',
        'institute_memberships',
        'institute_application_status_histories',
        'institute_application_documents',
        'institute_feature_states',
        'institutes',
        'institute_applications',
        'platform_role_assignments',
        'account_role_assignments',
        'user_identities',
        'users',
    ];

    protected function setUpCommittedTestData(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            $this->app[Kernel::class]->setArtisan(null);
            RefreshDatabaseState::$migrated = true;
        }

        $this->emptyCommittedTestData();
    }

    protected function tearDownCommittedTestData(): void
    {
        $this->emptyCommittedTestData();
    }

    private function emptyCommittedTestData(): void
    {
        foreach (self::COMMITTED_DATA_TABLES as $table) {
            DB::table($table)->delete();
        }
    }
}

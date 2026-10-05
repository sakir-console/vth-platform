<?php

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * For tests whose data must be committed so that a second database
 * connection can see and lock it (concurrency tests). Instead of wrapping the
 * test in a transaction, every data table is emptied before and after each
 * test; the migrations table, the access catalog and the academic catalog
 * (academic_levels, subjects, academic_level_subjects) are kept, so tests
 * that use this trait never insert catalog rows.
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
        // Phase 5 learner and assessment rows (the erasure order of spec
        // §3.8 extended): observations, paper marks and sheets, answers,
        // attempts, items and assessments first.
        'learning_misconception_observations',
        'assessment_paper_marks',
        'assessment_paper_sheets',
        'assessment_answers',
        'assessment_attempts',
        'assessment_items',
        'assessments',
        // Phase 4 learning, in the reserved erasure order (spec §3.0), then
        // the Phase 5 practice targets and wrong-answer links, and the
        // slides and check questions of content versions.
        'learning_badge_awards',
        'learning_star_events',
        'learning_remediation_steps',
        'learning_concept_mastery',
        'learning_concept_evidence',
        'learning_confusions',
        'learning_responses',
        'learning_run_questions',
        'learning_runs',
        'learning_remediations',
        'learning_profiles',
        'content_practice_targets',
        'content_check_misconception_links',
        'content_slide_translations',
        'content_slides',
        'content_check_item_translations',
        'content_check_items',
        'content_check_option_translations',
        'content_check_options',
        'content_check_question_concepts',
        'content_check_question_translations',
        'content_check_questions',
        // Phase 3 curriculum and content (both source_version_id columns are
        // nulled first, because the versions refer to each other).
        'content_version_events',
        'content_block_translations',
        'content_blocks',
        'content_version_concepts',
        'content_version_translations',
        'content_versions',
        'contents',
        'media_assets',
        // Phase 5 misconception catalogue and registry.
        'curriculum_misconception_translations',
        'curriculum_version_misconceptions',
        'learning_misconceptions',
        'curriculum_version_events',
        'curriculum_concept_prerequisites',
        'curriculum_topic_concepts',
        'curriculum_version_concept_translations',
        'curriculum_version_concepts',
        'learning_concepts',
        'curriculum_exercises',
        'curriculum_topic_translations',
        'curriculum_topics',
        'curriculum_chapter_translations',
        'curriculum_chapters',
        'curriculum_version_translations',
        'curriculum_versions',
        'curricula',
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
        DB::table('content_versions')->whereNotNull('source_version_id')->update(['source_version_id' => null]);
        DB::table('curriculum_versions')->whereNotNull('source_version_id')->update(['source_version_id' => null]);
        // A move (ManageEnrollments::move) links the new enrolment to the one it ended.
        DB::table('student_enrollments')->whereNotNull('previous_enrollment_id')->update(['previous_enrollment_id' => null]);

        foreach (self::COMMITTED_DATA_TABLES as $table) {
            DB::table($table)->delete();
        }
    }
}

<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('keeps the database catalog equal to the code catalog', function () {
    $roles = Role::query()->with('permissions')->orderBy('key')->get();

    expect($roles->pluck('key')->all())->toBe(['content_author', 'content_reviewer', 'global_admin', 'guardian', 'institute_admin', 'instructor', 'student']);

    foreach (RoleKey::cases() as $role) {
        $stored = $roles->firstWhere('key', $role->value);

        expect($stored->scope)->toBe($role->scope())
            ->and($stored->permissions->pluck('key')->sort()->values()->all())
            ->toBe(collect($role->baseline())->map->value->sort()->values()->all());

        foreach ($stored->permissions as $permission) {
            expect($permission->scope)->toBe($role->scope());
        }
    }

    expect(DB::table('permissions')->count())->toBe(54)
        ->and(RoleKey::Instructor->baseline())->toBe([
            PermissionKey::InstituteInstructorWorkspaceView, PermissionKey::InstituteAssignedClassesView, PermissionKey::InstituteAssignedContentView,
            PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteAssessmentsManage,
        ])
        ->and(RoleKey::Student->baseline())->toBe([PermissionKey::InstituteStudentWorkspaceView, PermissionKey::InstituteLearningUse, PermissionKey::InstituteAssessmentsTake])
        ->and(RoleKey::Student->ceiling())->toBe([PermissionKey::InstituteStudentWorkspaceView, PermissionKey::InstituteLearningUse, PermissionKey::InstituteAssessmentsTake])
        ->and(RoleKey::Student->delegable())->toBe([])
        ->and(RoleKey::Guardian->scope()->value)->toBe('account')
        ->and(RoleKey::Guardian->baseline())->toBe([PermissionKey::GuardianWorkspaceView, PermissionKey::GuardianChildrenView]);
});

it('is idempotent when the catalog migrations run again', function () {
    foreach (['2026_09_16_100006_insert_v1_access_catalog.php', '2026_09_17_100003_insert_instructor_access_catalog.php', '2026_09_18_100005_insert_student_guardian_access_catalog.php', '2026_09_19_100003_insert_feature_delegation_catalog.php', '2026_09_20_100013_insert_academic_catalog.php', '2026_09_27_100024_insert_curriculum_content_access_catalog.php', '2026_09_29_100020_insert_learning_access_catalog.php', '2026_10_01_100018_insert_phase5_access_catalog.php'] as $file) {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    expect(DB::table('roles')->count())->toBe(7)
        ->and(DB::table('permissions')->count())->toBe(54)
        ->and(DB::table('role_permissions')->count())->toBe(58)
        ->and(DB::table('academic_levels')->count())->toBe(1)
        ->and(DB::table('subjects')->count())->toBe(3)
        ->and(DB::table('academic_level_subjects')->count())->toBe(3);
});

it('allows one active platform role assignment per user and role, keeping revoked history', function () {
    $admin = globalAdmin();
    $roleId = Role::query()->where('key', 'global_admin')->value('id');

    expect(fn () => (new PlatformRoleAssignment)->forceFill(['user_id' => $admin->id, 'role_id' => $roleId, 'granted_at' => now()])->save())
        ->toThrow(UniqueConstraintViolationException::class);

    PlatformRoleAssignment::query()->update(['revoked_at' => now()]);
    (new PlatformRoleAssignment)->forceFill(['user_id' => $admin->id, 'role_id' => $roleId, 'granted_at' => now()])->save();

    expect(PlatformRoleAssignment::query()->count())->toBe(2);
});

it('enforces one open application per applicant and EIIN in the database', function () {
    $applicant = applicantUser();
    applicationFor($applicant, ['status' => ApplicationStatus::PendingGlobalApproval, 'submission_count' => 1]);

    expect(fn () => applicationFor($applicant, ['status' => ApplicationStatus::MoreInformationRequired, 'submission_count' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);

    applicationFor($applicant, ['status' => ApplicationStatus::Rejected]);
    applicationFor(applicantUser('01700001111'), ['status' => ApplicationStatus::PendingGlobalApproval]);

    expect(DB::table('institute_applications')->count())->toBe(3);
});

it('stores EIINs as strings with leading zeros and a binary collation', function () {
    $column = collect(Schema::getColumns('institute_applications'))->firstWhere('name', 'eiin');
    $application = applicationFor(applicantUser(), ['eiin' => '000123']);

    expect($column['type_name'])->toBe('varchar')
        ->and($column['collation'])->toBe('utf8mb4_bin')
        ->and($application->refresh()->eiin)->toBe('000123');
});

it('refuses audit properties outside the allow-list', function () {
    expect(fn () => app(AuditRecorder::class)->record('test.event', null, 'user', null, ['password' => 'secret']))
        ->toThrow(InvalidArgumentException::class);

    expect(AuditLog::query()->count())->toBe(0);
});

it('accepts the Phase 3 curriculum and content identifiers in audit records and still refuses unknown keys', function () {
    $keys = ['block_count', 'chapter_id', 'concept_id', 'content_id', 'content_version_id', 'curriculum_id', 'curriculum_version_id', 'kind', 'locales', 'media_id', 'reason_code', 'topic_id', 'variant'];

    $log = app(AuditRecorder::class)->record('test.event', null, 'content_version', null, array_fill_keys($keys, 'x'));

    expect(array_keys($log->refresh()->properties))->toEqualCanonicalizing($keys)
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'content_version', null, ['title' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'content_version', null, ['message' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(AuditLog::query()->count())->toBe(1);
});

it('accepts the Phase 4 question and slide counts in audit records', function () {
    $log = app(AuditRecorder::class)->record('test.event', null, 'content_version', null, ['content_version_id' => 'x', 'question_count' => 3, 'slide_count' => 0]);

    $properties = $log->refresh()->properties;
    ksort($properties);

    expect($properties)->toBe(['content_version_id' => 'x', 'question_count' => 3, 'slide_count' => 0])
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'content_version', null, ['stars' => 1]))->toThrow(InvalidArgumentException::class)
        ->and(AuditLog::query()->count())->toBe(1);
});

it('splits the Phase 5 catalog into 16 platform, 36 institute and 2 account permissions and 58 links', function () {
    $links = DB::table('role_permissions as rp')->join('roles as r', 'r.id', '=', 'rp.role_id')
        ->selectRaw('r.key as role, count(*) as links')->groupBy('r.key')->orderBy('r.key')->pluck('links', 'role')->map(fn ($count) => (int) $count)->all();

    expect(DB::table('permissions')->where('scope', 'platform')->count())->toBe(16)
        ->and(DB::table('permissions')->where('scope', 'institute')->count())->toBe(36)
        ->and(DB::table('permissions')->where('scope', 'account')->count())->toBe(2)
        ->and(DB::table('role_permissions')->count())->toBe(58)
        ->and($links)->toBe(['content_author' => 4, 'content_reviewer' => 4, 'global_admin' => 12, 'guardian' => 2, 'institute_admin' => 28, 'instructor' => 5, 'student' => 3])
        ->and(RoleKey::ContentAuthor->ceiling())->toBe(RoleKey::ContentAuthor->baseline())
        ->and(RoleKey::ContentReviewer->ceiling())->toBe(RoleKey::ContentReviewer->baseline())
        ->and(RoleKey::ContentAuthor->delegable())->toBe([])
        ->and(RoleKey::ContentReviewer->delegable())->toBe([])
        ->and(count(RoleKey::GlobalAdmin->baseline()))->toBe(12)
        ->and(count(RoleKey::InstituteAdmin->baseline()))->toBe(28)
        ->and(RoleKey::Instructor->delegable())->toBe([
            PermissionKey::InstituteProfileView, PermissionKey::InstituteInstructorApplicationsView, PermissionKey::InstituteInstructorApplicationsRequestInformation,
        ])
        ->and(RoleKey::InstituteAdmin->delegable())->toBe([])
        ->and(RoleKey::InstituteAdmin->ceiling())->toBe(RoleKey::InstituteAdmin->baseline());
});

it('adds the five Phase 5 permissions to exactly their roles (baseline = ceiling, never delegable)', function () {
    $phase5 = [
        PermissionKey::InstituteClassInsightsView->value => ['instructor'],
        PermissionKey::InstituteLearningOverviewView->value => ['institute_admin'],
        PermissionKey::InstituteAssessmentsManage->value => ['instructor'],
        PermissionKey::InstituteAssessmentsOversee->value => ['institute_admin'],
        PermissionKey::InstituteAssessmentsTake->value => ['student'],
    ];

    foreach ($phase5 as $key => $roles) {
        $permission = PermissionKey::from($key);
        $stored = DB::table('role_permissions as rp')->join('roles as r', 'r.id', '=', 'rp.role_id')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.key', $key)->orderBy('r.key')->pluck('r.key')->all();
        $holders = array_values(array_map(fn (RoleKey $role) => $role->value, array_filter(RoleKey::cases(), fn (RoleKey $role) => in_array($permission, $role->baseline(), true))));
        $ceilings = array_values(array_map(fn (RoleKey $role) => $role->value, array_filter(RoleKey::cases(), fn (RoleKey $role) => in_array($permission, $role->ceiling(), true))));
        $delegable = array_filter(RoleKey::cases(), fn (RoleKey $role) => in_array($permission, $role->delegable(), true));

        expect($stored)->toBe($roles, $key)
            ->and($holders)->toBe($roles, $key)
            ->and($ceilings)->toBe($roles, $key)
            ->and($delegable)->toBe([], $key)
            ->and(DB::table('permissions')->where('key', $key)->value('scope'))->toBe('institute');
    }
});

it('accepts the ten Phase 5 audit identifiers and counts and still refuses titles and notes', function () {
    $properties = [
        'assessment_id' => 'x', 'delivery' => 'paper', 'enrollment_ids' => ['a', 'b'], 'from_version' => 0, 'item_count' => 5,
        'mark_count' => 5, 'misconception_count' => 2, 'sheet_status' => 'entered', 'student_count' => 12, 'to_version' => 1,
    ];

    $log = app(AuditRecorder::class)->record('test.event', null, 'assessment', null, $properties);
    $stored = $log->refresh()->properties;
    ksort($stored);

    expect($stored)->toBe($properties)
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'assessment', null, ['title' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'assessment', null, ['note' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(AuditRecorder::class)->record('test.event', null, 'assessment', null, ['score' => 3]))->toThrow(InvalidArgumentException::class)
        ->and(AuditLog::query()->count())->toBe(1);
});

it('keeps credentials, contact details, notes and filenames out of audit records', function () {
    Storage::fake('institute_documents');

    $this->withHeaders(browserHeaders())->postJson('/api/v1/institute-applications/registrations', [
        'display_name' => 'Secret Person Name',
        'email' => 'private.person@example.com',
        'password' => 'very secret pass phrase',
        'password_confirmation' => 'very secret pass phrase',
        ...completeInstituteFields(['contact_email' => 'institute.private@example.com']),
    ])->assertCreated();

    $applicationId = DB::table('institute_applications')->value('id');
    $this->post('/api/v1/institute-applications/'.$applicationId.'/documents', ['file' => pdfUpload('secret-filename.pdf')], ['Accept' => 'application/json'])->assertCreated();
    $this->postJson('/api/v1/institute-applications/'.$applicationId.'/submit', ['version' => 1, 'declaration_accepted' => true, 'response_note' => 'secret response'])->assertOk();

    // Leave the applicant's browser session behind before acting as the reviewer.
    $this->flushHeaders();

    actAs($this, globalAdmin())
        ->postJson('/api/v1/admin/institute-applications/'.$applicationId.'/approve', ['version' => 2, 'applicant_note' => 'secret approval note', 'internal_note' => 'secret internal note'])
        ->assertOk();

    $records = AuditLog::query()->get()->map(fn (AuditLog $log) => json_encode($log->toArray(), JSON_UNESCAPED_UNICODE))->implode("\n");

    expect(AuditLog::query()->count())->toBeGreaterThanOrEqual(7);

    foreach (['very secret pass phrase', 'private.person@example.com', 'institute.private@example.com', 'Secret Person Name', 'secret-filename', 'secret response', 'secret approval note', 'secret internal note', '+88029123456'] as $sensitive) {
        expect($records)->not->toContain($sensitive);
    }
});

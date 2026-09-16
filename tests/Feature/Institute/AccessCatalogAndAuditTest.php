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

    expect($roles->pluck('key')->all())->toBe(['global_admin', 'guardian', 'institute_admin', 'instructor', 'student']);

    foreach (RoleKey::cases() as $role) {
        $stored = $roles->firstWhere('key', $role->value);

        expect($stored->scope)->toBe($role->scope())
            ->and($stored->permissions->pluck('key')->sort()->values()->all())
            ->toBe(collect($role->baseline())->map->value->sort()->values()->all());

        foreach ($stored->permissions as $permission) {
            expect($permission->scope)->toBe($role->scope());
        }
    }

    expect(DB::table('permissions')->count())->toBe(38)
        ->and(RoleKey::Instructor->baseline())->toBe([PermissionKey::InstituteInstructorWorkspaceView, PermissionKey::InstituteAssignedClassesView])
        ->and(RoleKey::Student->baseline())->toBe([PermissionKey::InstituteStudentWorkspaceView])
        ->and(RoleKey::Guardian->scope()->value)->toBe('account')
        ->and(RoleKey::Guardian->baseline())->toBe([PermissionKey::GuardianWorkspaceView, PermissionKey::GuardianChildrenView]);
});

it('is idempotent when the catalog migrations run again', function () {
    foreach (['2026_09_16_100006_insert_v1_access_catalog.php', '2026_09_17_100003_insert_instructor_access_catalog.php', '2026_09_18_100005_insert_student_guardian_access_catalog.php', '2026_09_19_100003_insert_feature_delegation_catalog.php', '2026_09_20_100013_insert_academic_catalog.php'] as $file) {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    expect(DB::table('roles')->count())->toBe(5)
        ->and(DB::table('permissions')->count())->toBe(38)
        ->and(DB::table('role_permissions')->count())->toBe(38)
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

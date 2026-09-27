<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Actions\ApproveInstructorApplication;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('creates an active membership and the Instructor role in one step and leaves the account unchanged', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $hash = $teacher->password;
    $application = instructorApplicationFor($teacher, $institute);

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1, 'applicant_note' => 'স্বাগতম!', 'internal_note' => 'Interviewed in person.'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.existing_membership', ['status' => 'active', 'roles' => ['instructor']]);

    $membership = InstituteMembership::query()->where('user_id', $teacher->id)->with('roles')->sole();
    $teacher->refresh();

    expect($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->source)->toBe(MembershipSource::InstructorApplication->value)
        ->and($membership->institute_id)->toBe($institute->id)
        ->and($membership->roles->pluck('key')->all())->toBe(['instructor'])
        ->and($application->refresh()->membership_id)->toBe($membership->id)
        ->and($application->decided_by_user_id)->toBe($admin->id)
        ->and($teacher->status)->toBe(AccountStatus::Active)
        ->and($teacher->password)->toBe($hash)
        ->and($teacher->must_change_password)->toBeFalse()
        ->and(UserIdentity::query()->whereNotNull('verified_at')->count())->toBe(0)
        ->and(AuditLog::query()->where('institute_id', $institute->id)->orderBy('id')->pluck('event')->slice(-3)->values()->all())->toBe([
            'instructor_application.approved',
            'institute_membership.created',
            'institute_membership.role_assigned',
        ]);

    actAs($this, $teacher)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.contexts.0.roles', ['instructor'])
        ->assertJsonPath('data.permissions.0.keys', ['institute.assigned_classes.view', 'institute.assigned_content.view', 'institute.instructor_workspace.view']);

    $this->getJson(institutePath($institute, '/instructor-workspace'))
        ->assertOk()
        ->assertJsonPath('data.institute.id', $institute->id)
        ->assertJsonPath('data.membership.roles', ['instructor'])
        ->assertJsonPath('data.membership.permissions', ['institute.assigned_classes.view', 'institute.assigned_content.view', 'institute.instructor_workspace.view'])
        ->assertJsonPath('data.profile.identities', [['type' => 'phone', 'value' => '+880 19•• •••• 55', 'verified' => false]])
        ->assertJsonPath('data.professional.designation', 'সহকারী শিক্ষক')
        ->assertJsonPath('data.approval.status', 'approved')
        ->assertJsonPath('data.approval.history.0.note', 'স্বাগতম!')
        ->assertDontSee('Interviewed in person.');
});

it('gives an instructor no Institute Admin access', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    memberOf($teacher, $institute, RoleKey::Instructor);
    $other = instructorApplicationFor(applicantUser('01966666666'), $institute);
    $adminMembership = InstituteMembership::query()->where('user_id', $admin->id)->sole();

    actAs($this, $teacher);

    foreach (['', '/memberships', '/application', '/instructor-applications', "/instructor-applications/{$other->id}"] as $suffix) {
        $this->getJson(institutePath($institute, $suffix))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }

    decideInstructorApplication($this, $institute, $other, 'request-information', ['version' => 1, 'message' => 'অনুমতি ছাড়া বার্তা।'])->assertForbidden();
    decideInstructorApplication($this, $institute, $other, 'approve', ['version' => 1])->assertForbidden();
    decideInstructorApplication($this, $institute, $other, 'reject', ['version' => 1, 'reason' => 'অনুমতি ছাড়া সিদ্ধান্ত।'])->assertForbidden();
    $this->postJson(institutePath($institute, '/setup/complete'))->assertForbidden();
    $this->postJson(institutePath($institute, "/memberships/{$adminMembership->id}/temporary-password"), ['current_password' => UserFactory::PASSWORD])->assertForbidden();

    expect($other->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval);
});

it('shows full contact details only in the reviewer detail, masked in the list', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = UserFactory::new()->withIdentity(IdentityType::Phone, '01955555555')->withIdentity(IdentityType::Email, 'teacher@example.com')->create();
    $application = instructorApplicationFor($teacher, $institute);

    actAs($this, $admin)->getJson(institutePath($institute, '/instructor-applications'))
        ->assertOk()
        ->assertJsonPath('data.0.applicant.identities', [
            ['type' => 'email', 'value' => 'te•••@e•••.com', 'verified' => false],
            ['type' => 'phone', 'value' => '+880 19•• •••• 55', 'verified' => false],
        ])
        ->assertDontSee('teacher@example.com');

    $this->getJson(institutePath($institute, "/instructor-applications/{$application->id}"))
        ->assertOk()
        ->assertJsonPath('data.applicant.identities', [
            ['type' => 'email', 'value' => 'teacher@example.com', 'verified' => false],
            ['type' => 'phone', 'value' => '+8801955555555', 'verified' => false],
        ])
        ->assertJsonPath('data.allowed_actions', ['request_information' => true, 'approve' => true, 'reject' => true]);
});

it('never reactivates a suspended or revoked membership', function (MembershipStatus $status) {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $membership = new InstituteMembership;
    $membership->forceFill(['institute_id' => $institute->id, 'user_id' => $teacher->id, 'status' => $status, 'source' => 'instructor_application', 'activated_at' => now()])->save();
    $application = instructorApplicationFor($teacher, $institute);

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1])
        ->assertStatus(422)
        ->assertJsonPath('code', 'instructor_application.membership_unavailable');

    expect($membership->refresh()->status)->toBe($status)
        ->and($membership->roles()->count())->toBe(0)
        ->and($application->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval);
})->with([MembershipStatus::Suspended, MembershipStatus::Revoked]);

it('refuses an applicant whose account is not active without changing it', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555', ['status' => AccountStatus::Suspended]);
    $application = instructorApplicationFor($teacher, $institute);

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1])
        ->assertStatus(422)
        ->assertJsonPath('code', 'instructor_application.applicant_ineligible')
        ->assertJsonPath('account_status', 'suspended');

    expect($teacher->refresh()->status)->toBe(AccountStatus::Suspended)
        ->and(InstituteMembership::query()->where('user_id', $teacher->id)->exists())->toBeFalse();
});

it('re-checks the institute and the reviewer’s own access inside the transaction', function () {
    [$institute, $admin] = readyInstitute();
    $application = instructorApplicationFor(applicantUser('01955555555'), $institute);
    $context = instituteContextFor($admin, $institute);
    $approve = fn () => app(ApproveInstructorApplication::class)->handle($admin, $context, $application->id, 1, null, null);
    $refusal = function () use ($approve): ?ApiErrorCode {
        try {
            $approve();
        } catch (RefusedRequest $refused) {
            return $refused->errorCode();
        }

        return null;
    };

    $institute->forceFill(['status' => InstituteStatus::Suspended])->save();
    expect($refusal())->toBe(ApiErrorCode::InstructorApplicationInstituteUnavailable);

    $institute->forceFill(['status' => InstituteStatus::Active, 'setup_completed_at' => null])->save();
    expect($refusal())->toBe(ApiErrorCode::InstructorApplicationInstituteUnavailable);

    $institute->forceFill(['setup_completed_at' => now()])->save();
    InstituteMembership::query()->where('user_id', $admin->id)->update(['status' => MembershipStatus::Suspended->value]);
    expect($refusal())->toBe(ApiErrorCode::MembershipInactive);

    InstituteMembership::query()->where('user_id', $admin->id)->update(['status' => MembershipStatus::Active->value]);
    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.instructor_applications.decide');
    expect($approve)->toThrow(AuthorizationException::class);

    expect(InstituteMembership::query()->count())->toBe(1)
        ->and($application->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval);
});

it('fails a repeated approval without a second role grant', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $application = instructorApplicationFor($teacher, $institute);

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1])->assertOk();
    decideInstructorApplication($this, $institute, $application, 'approve', ['version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_application.invalid_transition');

    $membership = InstituteMembership::query()->where('user_id', $teacher->id)->sole();

    expect(DB::table('institute_membership_roles')->where('membership_id', $membership->id)->count())->toBe(1)
        ->and(fn () => app(AssignInstituteRole::class)->handle($membership, RoleKey::Instructor, $admin))->toThrow(UniqueConstraintViolationException::class);
});

it('assigns only institute-scoped roles to memberships, through one writer', function () {
    [$institute, $admin] = readyInstitute();
    $membership = InstituteMembership::query()->where('user_id', $admin->id)->sole();

    expect(fn () => app(AssignInstituteRole::class)->handle($membership, RoleKey::GlobalAdmin, $admin))->toThrow(LogicException::class);

    $writers = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file) => str_contains((string) file_get_contents($file->getPathname()), "table('institute_membership_roles')"))
        ->map(fn (SplFileInfo $file) => str_replace('\\', '/', $file->getRelativePathname()))
        ->values()
        ->all();

    expect($writers)->toBe(['Modules/Institute/Actions/AssignInstituteRole.php']);
});

it('keeps instructor applications inside their institute', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $application = instructorApplicationFor(applicantUser('01955555555'), $other);

    actAs($this, $admin);
    $this->getJson(institutePath($institute, "/instructor-applications/{$application->id}"))->assertNotFound();
    decideInstructorApplication($this, $institute, $application, 'approve', ['version' => 1])->assertNotFound();
    decideInstructorApplication($this, $institute, $application, 'reject', ['version' => 1, 'reason' => 'অন্য প্রতিষ্ঠানের আবেদন।'])->assertNotFound();
    decideInstructorApplication($this, $institute, $application, 'request-information', ['version' => 1, 'message' => 'অন্য প্রতিষ্ঠানের আবেদন।'])->assertNotFound();
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson(institutePath($other, '/instructor-applications'))->assertNotFound();
    decideInstructorApplication($this, $other, $application, 'approve', ['version' => 1])->assertNotFound();

    actAs($this, globalAdmin('platform@example.com'))->getJson(institutePath($other, '/instructor-applications'))->assertNotFound();

    expect($application->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval)
        ->and(InstituteMembership::query()->where('institute_id', $other->id)->count())->toBe(1);
});

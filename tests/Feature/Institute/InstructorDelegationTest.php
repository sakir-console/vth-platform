<?php

require_once __DIR__.'/../../Helpers/Features.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Models\MembershipPermissionGrant;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

const EMPTY_REVISION = '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945';

function permissionsPath($institute, InstituteMembership $membership): string
{
    return institutePath($institute, "/memberships/{$membership->id}/permissions");
}

function savePermissions($test, $institute, InstituteMembership $membership, array $changes, ?string $revision = null)
{
    $revision ??= $test->getJson(permissionsPath($institute, $membership))->json('data.revision');

    return $test->patchJson(permissionsPath($institute, $membership), ['revision' => $revision, 'changes' => $changes]);
}

it('shows an Instructor’s delegable permissions with an empty revision before any grant', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    [$other, $otherAdmin] = readyInstitute('01822222222', '2002');
    $student = studentMemberOf($institute);

    expect(hash('sha256', '[]'))->toBe(EMPTY_REVISION);

    actAs($this, $admin)->getJson(permissionsPath($institute, $membership))
        ->assertOk()
        ->assertJsonPath('data.revision', EMPTY_REVISION)
        ->assertJsonPath('data.eligible', true)
        ->assertJsonPath('data.can_manage', true)
        ->assertJsonPath('data.permissions.*.key', ['institute.profile.view', 'institute.instructor_applications.view', 'institute.instructor_applications.request_information'])
        ->assertJsonPath('data.permissions.1', [
            'key' => 'institute.instructor_applications.view',
            'feature' => 'instructor_onboarding',
            'feature_enabled' => true,
            'granted' => false,
            'effective' => false,
            'granted_at' => null,
            'granted_by' => null,
        ])
        ->assertJsonPath('data.permissions.0.feature', null);

    $this->getJson(permissionsPath($institute, InstituteMembership::query()->where('user_id', $student->id)->sole()))->assertOk()->assertJsonPath('data.eligible', false);
    actAs($this, $otherAdmin)->getJson(institutePath($other, "/memberships/{$membership->id}/permissions"))->assertNotFound();
    actAs($this, $teacher)->getJson(permissionsPath($institute, $membership))->assertForbidden();
});

it('grants and revokes only the listed permissions, audits each change and pins saves to the revision', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    actAs($this, $admin);

    $granted = savePermissions($this, $institute, $membership, ['institute.instructor_applications.view' => true, 'institute.profile.view' => true], EMPTY_REVISION)
        ->assertOk()
        ->assertJsonPath('data.permissions.0.granted', true)
        ->assertJsonPath('data.permissions.1.effective', true)
        ->assertJsonPath('data.permissions.1.granted_by.id', $admin->id)
        ->assertJsonPath('data.permissions.2.granted', false);
    $revision = $granted->json('data.revision');
    expect($revision)->not->toBe(EMPTY_REVISION);

    savePermissions($this, $institute, $membership, ['institute.profile.view' => false], EMPTY_REVISION)->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('revision', $revision);
    savePermissions($this, $institute, $membership, ['institute.profile.view' => false], $revision)->assertOk()->assertJsonPath('data.permissions.0.granted', false)->assertJsonPath('data.permissions.1.granted', true);

    expect(AuditLog::query()->where('event', 'like', 'membership_permission.%')->orderBy('id')->pluck('event')->all())
        ->toBe(['membership_permission.granted', 'membership_permission.granted', 'membership_permission.revoked'])
        ->and(MembershipPermissionGrant::query()->count())->toBe(2);

    actAs($this, $teacher)->getJson('/api/v1/me')->assertOk();
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk();
    $this->getJson(institutePath($institute))->assertForbidden();
});

it('refuses non-delegable permissions, self changes, ineligible targets and grants beyond the granter’s own access', function () {
    [$institute, $admin] = readyInstitute();
    [, $membership] = instructorMember($institute);
    $student = studentMemberOf($institute);
    $adminMembership = InstituteMembership::query()->where('user_id', $admin->id)->where('institute_id', $institute->id)->sole();
    app(AssignInstituteRole::class)->handle($adminMembership, RoleKey::Instructor, $admin);
    actAs($this, $admin);

    foreach (['institute.memberships.view', 'institute.instructor_applications.decide', 'institute.student_applications.view', 'institute.instructor_permissions.manage', 'institute.anything'] as $key) {
        savePermissions($this, $institute, $membership, [$key => true], EMPTY_REVISION)->assertStatus(422)->assertJsonValidationErrors('changes');
    }

    savePermissions($this, $institute, $adminMembership, ['institute.profile.view' => true], EMPTY_REVISION)->assertForbidden()->assertJsonPath('code', 'permission_grant.self_forbidden');
    savePermissions($this, $institute, InstituteMembership::query()->where('user_id', $student->id)->sole(), ['institute.profile.view' => true], EMPTY_REVISION)
        ->assertStatus(422)->assertJsonPath('code', 'permission_grant.target_ineligible');

    [, $suspended] = instructorMember($institute, '01966666666');
    $suspended->forceFill(['status' => MembershipStatus::Suspended])->save();
    savePermissions($this, $institute, $suspended, ['institute.profile.view' => true], EMPTY_REVISION)->assertStatus(422)->assertJsonPath('code', 'permission_grant.target_ineligible');

    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.instructor_applications.view');
    savePermissions($this, $institute, $membership, ['institute.instructor_applications.view' => true], EMPTY_REVISION)->assertForbidden();
    expect(MembershipPermissionGrant::query()->count())->toBe(0);
});

it('keeps saved grants of a disabled feature when saving others, refuses new ones and reactivates them on re-enable', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    $global = globalAdmin();
    grantPermission($membership, PermissionKey::InstituteInstructorApplicationsView, $admin);
    setFeature($institute, FeatureKey::InstructorOnboarding, false, $global);
    actAs($this, $admin);

    $this->getJson(permissionsPath($institute, $membership))
        ->assertOk()
        ->assertJsonPath('data.permissions.1.granted', true)
        ->assertJsonPath('data.permissions.1.feature_enabled', false)
        ->assertJsonPath('data.permissions.1.effective', false);

    savePermissions($this, $institute, $membership, ['institute.profile.view' => true])->assertOk()->assertJsonPath('data.permissions.1.granted', true);
    savePermissions($this, $institute, $membership, ['institute.instructor_applications.request_information' => true])->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');

    actAs($this, $teacher)->getJson(institutePath($institute, '/instructor-applications'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    setFeature($institute, FeatureKey::InstructorOnboarding, true, $global);
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk();

    setFeature($institute, FeatureKey::InstructorOnboarding, false, $global);
    actAs($this, $admin);
    savePermissions($this, $institute, $membership, ['institute.instructor_applications.view' => false])->assertOk()->assertJsonPath('data.permissions.1.granted', false);
});

it('gives a delegated Instructor a restricted review without notes, full contacts or decisions, and forbids self-review', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    grantPermission($membership, PermissionKey::InstituteInstructorApplicationsView, $admin);
    grantPermission($membership, PermissionKey::InstituteInstructorApplicationsRequestInformation, $admin);
    $applicant = applicantUser('01955555555');
    $application = instructorApplicationFor($applicant, $institute);

    actAs($this, $admin)->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), [
        'version' => 1, 'message' => 'অনুগ্রহ করে শ্রেণির তথ্য দিন।', 'internal_note' => 'Secret admin review note',
    ])->assertOk();
    InstructorApplication::query()->whereKey($application->id)->update(['status' => InstructorApplicationStatus::PendingInstituteApproval->value, 'version' => 3]);

    $detail = actAs($this, $teacher)->getJson(institutePath($institute, "/instructor-applications/{$application->id}"))
        ->assertOk()
        ->assertJsonPath('data.restricted', true)
        ->assertJsonPath('data.existing_membership', null)
        ->assertJsonPath('data.allowed_actions', ['request_information' => true, 'approve' => false, 'reject' => false])
        ->assertJsonPath('data.applicant.identities.0.value', '+880 19•• •••• 55');

    expect(array_keys($detail->json('data.applicant')))->toBe(['id', 'display_name', 'identities'])
        ->and(array_keys($detail->json('data.history.0')))->toBe(['id', 'from_status', 'to_status', 'actor_role', 'note', 'created_at']);
    $detail->assertDontSee('Secret admin review note')->assertDontSee('+8801955555555');

    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), ['version' => 3, 'message' => 'আরেকটু তথ্য দিন।', 'internal_note' => 'Mine'])
        ->assertStatus(422)->assertJsonValidationErrors('internal_note');
    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/approve"), ['version' => 3])->assertForbidden();
    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/reject"), ['version' => 3, 'reason' => 'এই আবেদন গ্রহণ করা যাচ্ছে না।'])->assertForbidden();
    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), ['version' => 3, 'message' => 'আরেকটু তথ্য দিন।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'more_information_required')
        ->assertJsonPath('data.restricted', true);

    $own = instructorApplicationFor($teacher, $institute, ['status' => InstructorApplicationStatus::PendingInstituteApproval]);
    $this->postJson(institutePath($institute, "/instructor-applications/{$own->id}/request-information"), ['version' => 1, 'message' => 'নিজের আবেদনে তথ্য চাই।'])
        ->assertForbidden()->assertJsonPath('code', 'instructor_application.self_review_forbidden');

    $token = issueTokenFor($this, '01977777777', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), ['version' => 4, 'message' => 'টোকেন দিয়ে তথ্য চাই।'])->assertForbidden();

    actAs($this, $admin)->getJson(institutePath($institute, "/instructor-applications/{$application->id}"))->assertOk()->assertJsonPath('data.restricted', false)->assertSee('Secret admin review note');
});

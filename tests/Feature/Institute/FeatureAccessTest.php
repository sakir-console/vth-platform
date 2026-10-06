<?php

require_once __DIR__.'/../../Helpers/Features.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Actions\RequestInstructorApplicationInformation;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function institutePermissionKeys($test, $institute): array
{
    return collect($test->getJson('/api/v1/me')->assertOk()->json('data.permissions'))->firstWhere('institute_id', $institute->id)['keys'] ?? [];
}

it('keeps every existing role’s permissions unchanged while all features keep their defaults', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher] = instructorMember($institute);
    $student = studentMemberOf($institute);

    // Phase 5: `class_insights` and `assessments` are off by default (spec §4.1), so the two
    // Institute Admin baseline permissions they cover stay paused until they are switched on.
    $paused = [PermissionKey::InstituteLearningOverviewView->value, PermissionKey::InstituteAssessmentsOversee->value];

    actAs($this, $admin);
    expect(institutePermissionKeys($this, $institute))->toBe(collect(RoleKey::InstituteAdmin->baseline())->map->value->diff($paused)->sort()->values()->all());
    actAs($this, $teacher);
    expect(institutePermissionKeys($this, $institute))->toBe(['institute.assigned_classes.view', 'institute.assigned_content.view', 'institute.instructor_workspace.view']);
    actAs($this, $student);
    expect(institutePermissionKeys($this, $institute))->toBe(['institute.student_workspace.view']);
});

it('pauses a disabled feature for sessions on the next request and restores it when re-enabled, keeping core and account access', function () {
    [$institute, $admin] = readyInstitute();
    $global = globalAdmin();
    actAs($this, $admin);
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk();

    setFeature($institute, FeatureKey::InstructorOnboarding, false, $global);

    $this->getJson(institutePath($institute, '/instructor-applications'))
        ->assertForbidden()
        ->assertJsonPath('code', 'institute.feature_disabled')
        ->assertJsonPath('feature', 'instructor_onboarding');
    $this->getJson(institutePath($institute))->assertOk();
    $this->getJson(institutePath($institute, '/memberships'))->assertOk();
    $this->getJson(institutePath($institute, '/student-applications'))->assertOk();

    $me = $this->getJson('/api/v1/me')->assertOk();
    $context = collect($me->json('data.contexts'))->firstWhere('institute_id', $institute->id);
    // Phase 4: `learning` is off by default (D-156), so it is listed too; so are Phase 5's
    // `class_insights` and `assessments` (spec §4.1).
    expect($context['disabled_features'])->toBe(['instructor_onboarding', 'learning', 'class_insights', 'assessments'])
        ->and($context['paused_permissions'])->toContain('institute.instructor_applications.view', 'institute.instructor_accounts.create')
        ->and($context['paused_permissions'])->not->toContain('institute.student_applications.view')
        // Default-off features never switched on here are not rolled out yet; a switched-off default is paused.
        ->and($context['never_enabled_features'])->toBe(['learning', 'class_insights', 'assessments'])
        ->and(institutePermissionKeys($this, $institute))->not->toContain('institute.instructor_applications.view', 'institute.instructor_accounts.create');

    setFeature($institute, FeatureKey::InstructorOnboarding, true, $global);
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk();
});

it('tells a feature never switched on apart from one paused after being on', function () {
    [$institute, $admin] = readyInstitute();
    $global = globalAdmin();
    actAs($this, $admin);
    $context = function () use ($institute): array {
        return collect($this->getJson('/api/v1/me')->assertOk()->json('data.contexts'))->firstWhere('institute_id', $institute->id);
    };
    $features = fn (): array => collect($this->getJson(institutePath($institute))->assertOk()->json('data.features'))
        ->mapWithKeys(fn (array $feature): array => [$feature['key'] => [$feature['enabled'], $feature['never_enabled']]])
        ->all();

    expect($context()['never_enabled_features'])->toBe(['learning', 'class_insights', 'assessments'])
        ->and($features())->toMatchArray(['academics' => [true, false], 'class_insights' => [false, true], 'assessments' => [false, true]]);

    // Switched on and off again: now paused, no longer "never enabled".
    setFeature($institute, FeatureKey::ClassInsights, true, $global);
    setFeature($institute, FeatureKey::ClassInsights, false, $global);
    setFeature($institute, FeatureKey::Academics, false, $global);

    expect($context()['never_enabled_features'])->toBe(['learning', 'assessments'])
        ->and($context()['disabled_features'])->toBe(['academics', 'learning', 'class_insights', 'assessments'])
        ->and($features())->toMatchArray(['academics' => [false, false], 'class_insights' => [false, false], 'assessments' => [false, true]]);
});

it('applies feature changes to existing bearer tokens without widening their abilities', function () {
    [$institute] = readyInstitute();
    $global = globalAdmin();
    $token = issueTokenFor($this, '01811111111', ['institute:read']);
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson(institutePath($institute, '/student-applications'))->assertOk();
    setFeature($institute, FeatureKey::StudentOnboarding, false, $global);
    $this->withToken($token)->getJson(institutePath($institute, '/student-applications'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    $this->withToken($token)->postJson(institutePath($institute, '/setup/complete'))->assertForbidden();

    setFeature($institute, FeatureKey::StudentOnboarding, true, $global);
    $this->withToken($token)->getJson(institutePath($institute, '/student-applications'))->assertOk();
});

it('re-checks the feature inside a writer’s transaction with a context resolved before the change', function () {
    [$institute, $admin] = readyInstitute();
    $application = instructorApplicationFor(applicantUser('01955555555'), $institute);
    $context = instituteContextFor($admin, $institute);

    setFeature($institute, FeatureKey::InstructorOnboarding, false, globalAdmin());

    try {
        app(RequestInstructorApplicationInformation::class)->handle($admin, $context, $application->id, 1, 'অনুগ্রহ করে আরও তথ্য দিন।', null);
        $code = null;
    } catch (RefusedRequest $refused) {
        $code = $refused->errorCode();
    }

    expect($code)->toBe(ApiErrorCode::InstituteFeatureDisabled)
        ->and($application->refresh()->version)->toBe(1);
});

it('makes a delegated grant effective at once for sessions and tokens, and removes it at once', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    actAs($this, $teacher);
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    $grant = grantPermission($membership, PermissionKey::InstituteInstructorApplicationsView, $admin);

    $this->getJson(institutePath($institute, '/instructor-applications'))->assertOk();
    expect(institutePermissionKeys($this, $institute))->toBe(['institute.assigned_classes.view', 'institute.assigned_content.view', 'institute.instructor_applications.view', 'institute.instructor_workspace.view']);

    $token = issueTokenFor($this, '01977777777', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(institutePath($institute, '/instructor-applications'))->assertOk();

    $grant->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $admin->id])->save();
    $this->withToken($token)->getJson(institutePath($institute, '/instructor-applications'))->assertForbidden();
});

it('never lets Students or Instructors reach core staff pages through core or stray grant rows', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $teacherMembership] = instructorMember($institute);
    $student = studentMemberOf($institute);
    $studentMembership = InstituteMembership::query()->where('user_id', $student->id)->sole();

    foreach ([$teacherMembership, $studentMembership] as $membership) {
        foreach ([PermissionKey::InstituteMembershipsView, PermissionKey::InstituteSetupComplete, PermissionKey::InstituteInstructorPermissionsManage, PermissionKey::InstituteApplicationHistoryView] as $permission) {
            grantPermission($membership, $permission, $admin);
        }
    }

    foreach ([$teacher, $student] as $person) {
        actAs($this, $person);
        $this->getJson(institutePath($institute, '/memberships'))->assertForbidden();
        $this->getJson(institutePath($institute, '/application'))->assertForbidden();
        $this->postJson(institutePath($institute, '/setup/complete'))->assertForbidden();
        expect(institutePermissionKeys($this, $institute))->not->toContain('institute.memberships.view', 'institute.setup.complete', 'institute.instructor_permissions.manage');
    }
});

it('keeps access another role authorises when an Instructor grant is removed from a multi-role membership', function () {
    [$institute, $admin] = readyInstitute();
    $adminMembership = InstituteMembership::query()->where('user_id', $admin->id)->where('institute_id', $institute->id)->sole();
    app(AssignInstituteRole::class)->handle($adminMembership, RoleKey::Instructor, $admin);
    $grant = grantPermission($adminMembership, PermissionKey::InstituteInstructorApplicationsView, globalAdmin());

    $grant->forceFill(['revoked_at' => now()])->save();

    actAs($this, $admin)->getJson(institutePath($institute, '/instructor-applications'))->assertOk();
});

it('gives a suspended membership nothing, whatever its grants', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    grantPermission($membership, PermissionKey::InstituteInstructorApplicationsView, $admin);
    $membership->forceFill(['status' => MembershipStatus::Suspended])->save();

    actAs($this, $teacher)->getJson(institutePath($institute, '/instructor-applications'))->assertForbidden()->assertJsonPath('code', 'institute.membership_inactive');
});

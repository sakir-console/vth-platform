<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function instituteUrl(Institute $institute, string $suffix = ''): string
{
    return '/api/v1/institutes/'.$institute->id.$suffix;
}

function tokenWith(User $user, array $abilities = []): string
{
    return test()->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Phone', 'abilities' => $abilities])
        ->assertCreated()
        ->json('data.token');
}

it('describes platform and institute roles, contexts and scoped permissions in /me', function () {
    $admin = globalAdmin();
    $institute = approvedInstituteFor($admin, globalAdmin('other-admin@example.com'));

    actAs($this, $admin)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.roles', [
            ['key' => 'global_admin', 'scope' => 'platform'],
            ['key' => 'institute_admin', 'scope' => 'institute', 'institute_id' => $institute->id],
        ])
        ->assertJsonPath('data.contexts.0', ['type' => 'platform', 'key' => 'platform'])
        ->assertJsonPath('data.contexts.1.key', 'institute:'.$institute->id)
        ->assertJsonPath('data.default_context', 'platform')
        ->assertJsonPath('data.permissions.0.scope', 'platform')
        ->assertJsonPath('data.permissions.1', [
            'scope' => 'institute',
            'institute_id' => $institute->id,
            'keys' => [
                'institute.academic_structure.manage',
                'institute.academic_structure.view',
                'institute.application_history.view',
                'institute.content_library.view',
                'institute.enrollments.manage',
                'institute.enrollments.view',
                'institute.guardian_accounts.create',
                'institute.guardian_links.decide',
                'institute.guardian_links.view',
                'institute.instructor_accounts.create',
                'institute.instructor_applications.decide',
                'institute.instructor_applications.request_information',
                'institute.instructor_applications.view',
                'institute.instructor_assignments.manage',
                'institute.instructor_assignments.view',
                'institute.instructor_credentials.reissue',
                'institute.instructor_permissions.manage',
                'institute.instructor_permissions.view',
                'institute.memberships.view',
                'institute.profile.view',
                'institute.setup.complete',
                'institute.student_accounts.create',
                'institute.student_applications.decide',
                'institute.student_applications.request_information',
                'institute.student_applications.view',
                'institute.student_credentials.reissue',
            ],
        ])
        ->assertJsonPath('data.memberships.0.usable', true);
});

it('lists suspended memberships without granting a context', function () {
    $applicant = applicantUser();
    approvedInstituteFor($applicant);
    InstituteMembership::query()->update(['status' => MembershipStatus::Suspended->value]);

    $this->actingAs($applicant)->getJson('/api/v1/me')
        ->assertJsonPath('data.memberships.0.status', 'suspended')
        ->assertJsonPath('data.memberships.0.usable', false)
        ->assertJsonPath('data.contexts', [])
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.permissions', []);
});

it('serves the Institute Admin panel for the institute in the path', function () {
    $applicant = applicantUser();
    $institute = approvedInstituteFor($applicant);

    $this->actingAs($applicant)->getJson(instituteUrl($institute))
        ->assertOk()
        ->assertJsonPath('data.id', $institute->id)
        ->assertJsonPath('data.membership.roles', ['institute_admin'])
        ->assertJsonPath('data.setup.complete', false);

    $this->getJson(instituteUrl($institute, '/memberships'))->assertOk()->assertJsonPath('data.0.user.id', $applicant->id);

    $application = $this->getJson(instituteUrl($institute, '/application'))->assertOk()->assertJsonPath('data.status', 'approved');
    expect($application->getContent())->not->toContain('internal_note');

    $this->postJson(instituteUrl($institute, '/setup/complete'), ['institute_id' => '01JXXXXXXXXXXXXXXXXXXXXXXX'])
        ->assertOk()
        ->assertJsonPath('data.setup.complete', true);
    $this->postJson(instituteUrl($institute, '/setup/complete'))->assertOk();

    expect(AuditLog::query()->where('event', 'institute.setup_completed')->count())->toBe(1);
});

it('answers 404 for institutes the user does not belong to, including for Global Admins', function () {
    $applicant = applicantUser();
    $own = approvedInstituteFor($applicant, state: ['eiin' => '10001']);
    $foreign = approvedInstituteFor(applicantUser('01722220000'), state: ['eiin' => '10002']);

    $this->actingAs($applicant);
    $this->getJson(instituteUrl($own))->assertOk();
    $this->getJson(instituteUrl($foreign))->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    $this->getJson(instituteUrl($foreign, '/memberships'))->assertNotFound();
    $this->postJson(instituteUrl($foreign, '/setup/complete'))->assertNotFound();
    $this->getJson('/api/v1/institutes/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    $this->getJson('/api/v1/institutes/not-a-ulid')->assertNotFound();

    actAs($this, globalAdmin('platform@example.com'))->getJson(instituteUrl($own))->assertNotFound();

    expect($foreign->refresh()->setup_completed_at)->toBeNull();
});

it('rejects suspended memberships and inactive institutes on the next request', function () {
    $applicant = applicantUser();
    $institute = approvedInstituteFor($applicant);
    $this->actingAs($applicant);

    $this->getJson(instituteUrl($institute))->assertOk();

    InstituteMembership::query()->update(['status' => MembershipStatus::Suspended->value]);
    $this->getJson(instituteUrl($institute))->assertForbidden()->assertJsonPath('code', 'institute.membership_inactive');

    InstituteMembership::query()->update(['status' => MembershipStatus::Active->value]);
    $institute->forceFill(['status' => InstituteStatus::Suspended])->save();
    $this->getJson(instituteUrl($institute))->assertForbidden()->assertJsonPath('code', 'institute.membership_inactive');

    $institute->forceFill(['status' => InstituteStatus::Active])->save();
    $institute->delete();
    $this->getJson(instituteUrl($institute))->assertNotFound();
});

it('ends institute access when the account itself is suspended', function () {
    $applicant = applicantUser();
    $institute = approvedInstituteFor($applicant);
    $applicant->forceFill(['status' => AccountStatus::Suspended])->save();

    $this->actingAs($applicant)->getJson(instituteUrl($institute))
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.account_suspended');
});

it('requires token abilities in addition to permissions', function () {
    $applicant = applicantUser('01712345678');
    $institute = approvedInstituteFor($applicant);

    $standard = tokenWith($applicant);
    $this->withToken($standard)->getJson(instituteUrl($institute))->assertForbidden();
    $this->withToken($standard)->getJson('/api/v1/institute-applications')->assertForbidden();

    $this->app['auth']->forgetGuards();
    $scoped = tokenWith($applicant, ['institute:read', 'institute-applications:read', 'platform:read']);
    $this->withToken($scoped)->getJson('/api/v1/me')
        ->assertJsonPath('data.authentication.token_abilities', ['account:read', 'account:update', 'account:password', 'tokens:manage', 'institute-applications:read', 'institute:read']);
    $this->withToken($scoped)->getJson(instituteUrl($institute))->assertOk();
    $this->withToken($scoped)->postJson(instituteUrl($institute, '/setup/complete'))->assertForbidden();

    // A platform ability on a token cannot replace the missing permission.
    $this->app['auth']->forgetGuards();
    $forged = $applicant->createToken('forged', ['platform:read'])->plainTextToken;
    $this->withToken($forged)->getJson('/api/v1/admin/institute-applications')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
});

it('supports Global Admin bearer tokens with explicit platform abilities, and never widens existing tokens', function () {
    $admin = globalAdmin();
    $application = submittedApplicationFor(applicantUser('01798765432'));

    $issued = $this->postJson('/api/v1/auth/tokens', ['identifier' => 'admin@example.com', 'password' => 'correct horse battery', 'device_name' => 'Tablet', 'abilities' => ['platform:read', 'platform:write']])
        ->assertCreated()
        ->json('data.token');

    $this->withToken($issued)->getJson('/api/v1/admin/institute-applications')->assertOk()->assertJsonPath('data.0.id', $application->id);
    $this->withToken($issued)->postJson('/api/v1/admin/institute-applications/'.$application->id.'/approve', ['version' => 1])->assertOk();

    $this->app['auth']->forgetGuards();
    $oldToken = $admin->createToken('before-role', ['account:read'])->plainTextToken;
    $this->withToken($oldToken)->getJson('/api/v1/admin/institutes')->assertForbidden();
});

it('has no blanket authorization bypass', function () {
    $gate = Gate::getFacadeRoot();
    $before = (fn () => $this->beforeCallbacks)->call($gate);

    expect($before)->toBe([]);
});

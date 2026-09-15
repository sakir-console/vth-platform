<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Models\AccountRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/**
 * @return array<string, mixed>
 */
function guardianRegistration(array $overrides = []): array
{
    return [
        'display_name' => 'সালমা বেগম',
        'phone' => '01955555555',
        'password' => 'a long guardian pass phrase',
        'password_confirmation' => 'a long guardian pass phrase',
        ...$overrides,
    ];
}

it('registers a guardian with the account-scoped Guardian role and no institute membership', function () {
    $this->withHeaders(browserHeaders())->postJson('/api/v1/guardian-accounts/registrations', guardianRegistration())
        ->assertCreated()
        ->assertJsonPath('data.session_started', true);

    $user = UserIdentity::query()->where('identifier', '+8801955555555')->sole()->user;

    expect(AccountRoleAssignment::query()->where('user_id', $user->id)->active()->count())->toBe(1)
        ->and($user->identities()->whereNotNull('verified_at')->count())->toBe(0);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.roles', [['key' => 'guardian', 'scope' => 'account']])
        ->assertJsonPath('data.contexts', [['type' => 'guardian', 'key' => 'guardian']])
        ->assertJsonPath('data.permissions', [['scope' => 'account', 'keys' => ['guardian.children.view', 'guardian.workspace.view']]])
        ->assertJsonPath('data.memberships', [])
        ->assertJsonPath('data.guardian.verified_children', 0);
});

it('refuses an identifier that already belongs to an account and never gives that account a role', function () {
    $existing = applicantUser('01955555555');
    $hash = $existing->password;

    $this->withHeaders(browserHeaders())->postJson('/api/v1/guardian-accounts/registrations', guardianRegistration())
        ->assertStatus(422)
        ->assertJsonValidationErrors('identifier');

    expect($existing->refresh()->password)->toBe($hash)
        ->and(AccountRoleAssignment::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
});

it('shows a pending guardian their applications, requests and invitations with no verified children', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    $application = studentApplicationFor($guardian, $institute);
    $student = studentMemberOf($institute, 'swaitkid1');
    guardianLinkFor($guardian, $student, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null, 'linked_by_user_id' => $admin->id]);
    $otherStudent = studentMemberOf($institute, 'srequest1');
    $this->actingAs($guardian)->postJson('/api/v1/guardian-links', ['requested_institute_id' => $institute->id, 'student_username' => 'srequest1', 'relationship' => 'mother', 'declaration_accepted' => true])->assertStatus(202);

    $overview = actAs($this, $guardian)->getJson('/api/v1/guardian/overview')
        ->assertOk()
        ->assertJsonPath('data.is_guardian', true)
        ->assertJsonPath('data.children', [])
        ->assertJsonPath('data.applications.0.id', $application->id)
        ->assertJsonPath('data.link_requests.0.requested_student_username', 'srequest1')
        ->assertJsonCount(1, 'data.invitations');

    // An invitation shows only what is needed to recognise it.
    expect(array_keys($overview->json('data.invitations.0')))->toBe(['id', 'status', 'origin', 'relationship', 'version', 'created_at', 'institute', 'paused', 'allowed_actions'])
        ->and($overview->getContent())->not->toContain($student->display_name)
        ->and($overview->getContent())->not->toContain($otherStudent->display_name)
        ->and($overview->getContent())->not->toContain('swaitkid1');

    $this->getJson(childPath($student))->assertNotFound();
    $this->getJson(childPath($otherStudent))->assertNotFound();
    $this->getJson(institutePath($institute))->assertNotFound();
});

it('exposes no child data before a link is verified, and none after it ends', function (GuardianLinkStatus $status) {
    [$institute] = readyInstitute();
    $guardian = guardianUser();
    $student = studentMemberOf($institute);
    guardianLinkFor($guardian, $student, $institute, ['status' => $status]);

    actAs($this, $guardian)->getJson(childPath($student))->assertNotFound();
    $this->getJson('/api/v1/guardian/overview')->assertOk()->assertDontSee($student->display_name);
})->with([GuardianLinkStatus::PendingVerification, GuardianLinkStatus::Rejected, GuardianLinkStatus::Declined, GuardianLinkStatus::Withdrawn, GuardianLinkStatus::Revoked]);

it('never grants a child through the Guardian role alone', function () {
    [$institute] = readyInstitute();
    $student = studentMemberOf($institute);

    actAs($this, guardianUser())->getJson(childPath($student))->assertNotFound();
});

it('refuses child access when the verified link exists but the role or the child is not usable', function () {
    [$institute] = readyInstitute();
    $guardian = guardianUser();
    $student = studentMemberOf($institute);
    guardianLinkFor($guardian, $student, $institute);

    actAs($this, $guardian)->getJson(childPath($student))->assertOk()->assertJsonPath('data.student.username', 'stestkid1');

    InstituteMembership::query()->where('user_id', $student->id)->update(['status' => 'suspended']);
    $this->getJson(childPath($student))->assertForbidden()->assertJsonPath('code', 'guardian_link.inactive');

    InstituteMembership::query()->where('user_id', $student->id)->update(['status' => 'active']);
    AccountRoleAssignment::query()->where('user_id', $guardian->id)->update(['revoked_at' => now()]);
    $this->getJson(childPath($student))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
});

it('limits bearer tokens to the guardian abilities they were issued with', function () {
    [$institute] = readyInstitute();
    $guardian = guardianUser();
    $student = studentMemberOf($institute);
    $link = guardianLinkFor($guardian, $student, $institute, ['is_primary' => true]);

    $none = issueTokenFor($this, '01955555555', ['institute:read']);
    $read = issueTokenFor($this, '01955555555', ['guardian:read']);
    app('auth')->forgetGuards();

    $this->withToken($none)->getJson('/api/v1/guardian/overview')->assertForbidden();
    $this->withToken($none)->getJson(childPath($student))->assertForbidden();
    app('auth')->forgetGuards();
    $this->withToken($read)->getJson(childPath($student))->assertOk();
    $this->withToken($read)->postJson("/api/v1/guardian-links/{$link->id}/revoke", ['version' => 1])->assertForbidden();

    expect($link->refresh()->status)->toBe(GuardianLinkStatus::Verified);
});

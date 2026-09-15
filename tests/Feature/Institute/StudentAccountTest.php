<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\AccountRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('creates a student and a new guardian in one transaction with one-time temporary passwords', function () {
    [$institute, $admin] = readyInstitute();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });

    $response = createStudentAccountVia(actAs($this, $admin), $institute, [
        'guardian' => ['display_name' => 'সালমা বেগম', 'phone' => '01955555555', 'relationship' => 'mother'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.membership.roles', ['student'])
        ->assertJsonPath('data.guardian.state', 'created')
        ->assertJsonPath('data.guardian.link.status', 'verified')
        ->assertJsonPath('data.guardian.link.is_primary', true);

    $studentPassword = (string) $response->json('data.credentials.temporary_password');
    $guardianPassword = (string) $response->json('data.guardian.credentials.temporary_password');
    $username = (string) $response->json('data.username');
    $student = UserIdentity::query()->where('identifier', $username)->sole()->user;
    $guardian = UserIdentity::query()->where('identifier', '+8801955555555')->sole()->user;

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Hash::check($studentPassword, (string) $student->password))->toBeTrue()
        ->and($student->must_change_password)->toBeTrue()
        ->and(Hash::check($guardianPassword, (string) $guardian->password))->toBeTrue()
        ->and($guardian->must_change_password)->toBeTrue()
        ->and(AccountRoleAssignment::query()->where('user_id', $guardian->id)->active()->exists())->toBeTrue()
        ->and(InstituteMembership::query()->where('user_id', $guardian->id)->exists())->toBeFalse();

    $stored = json_encode([AuditLog::query()->get()->toArray(), DB::table('users')->get(), DB::table('guardian_student_links')->get()]);
    expect($stored)->not->toContain($studentPassword)->not->toContain($guardianPassword)
        ->and(implode("\n", $logged))->not->toContain($studentPassword)->not->toContain($guardianPassword);

    // The guardian signs in, must change the password, then sees the child.
    app('auth')->forgetGuards();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01955555555', $guardianPassword))->assertNoContent();
    $this->getJson(childPath($student))->assertForbidden()->assertJsonPath('code', 'auth.password_change_required');
    $this->putJson('/api/v1/me/password', ['current_password' => $guardianPassword, 'password' => 'salma own pass phrase', 'password_confirmation' => 'salma own pass phrase'])->assertOk();
    $this->getJson(childPath($student))->assertOk()->assertJsonPath('data.student.credentials_state', 'temporary');
});

it('invites an existing account without changing it; the guardian must accept first', function () {
    [$institute, $admin] = readyInstitute();
    $existing = applicantUser('01955555555');
    $existing->createToken('Phone');
    $before = User::query()->whereKey($existing->id)->first(['password', 'status', 'must_change_password', 'password_changed_at'])->toArray();

    $response = createStudentAccountVia(actAs($this, $admin), $institute, [
        'guardian' => ['display_name' => 'অন্য নাম', 'phone' => '01955555555', 'relationship' => 'father'],
    ])->assertCreated()->assertJsonPath('data.guardian.state', 'invited')->assertJsonPath('data.guardian.credentials', null);

    $student = UserIdentity::query()->where('identifier', $response->json('data.username'))->sole()->user;
    $link = GuardianStudentLink::query()->sole();

    expect(User::query()->whereKey($existing->id)->first(['password', 'status', 'must_change_password', 'password_changed_at'])->toArray())->toBe($before)
        ->and($existing->refresh()->display_name)->not->toBe('অন্য নাম')
        ->and($existing->tokens()->count())->toBe(1)
        ->and(AccountRoleAssignment::query()->where('user_id', $existing->id)->exists())->toBeFalse()
        ->and($link->status)->toBe(GuardianLinkStatus::PendingGuardianAcceptance);

    actAs($this, $existing)->getJson(childPath($student))->assertNotFound();
    $this->getJson('/api/v1/guardian/overview')
        ->assertOk()
        ->assertJsonPath('data.is_guardian', false)
        ->assertJsonPath('data.invitations.0.institute.id', $institute->id)
        ->assertDontSee($student->display_name)
        ->assertDontSee((string) $response->json('data.username'));

    $this->postJson("/api/v1/guardian-links/{$link->id}/accept", ['version' => 1])->assertOk()->assertJsonPath('data.status', 'verified');

    expect(AccountRoleAssignment::query()->where('user_id', $existing->id)->active()->exists())->toBeTrue()
        ->and($link->refresh()->guardian_accepted_at)->not->toBeNull();
    $this->getJson(childPath($student))->assertOk();
});

it('keeps a declined invitation as history', function () {
    [$institute, $admin] = readyInstitute();
    $existing = applicantUser('01955555555');
    createStudentAccountVia(actAs($this, $admin), $institute, ['guardian' => ['display_name' => 'সালমা', 'phone' => '01955555555', 'relationship' => 'mother']])->assertCreated();
    $link = GuardianStudentLink::query()->sole();

    actAs($this, $existing)->postJson("/api/v1/guardian-links/{$link->id}/decline", ['version' => 1])->assertOk()->assertJsonPath('data.status', 'declined');

    expect($link->refresh()->status)->toBe(GuardianLinkStatus::Declined)
        ->and(AuditLog::query()->where('event', 'guardian_link.declined')->exists())->toBeTrue();
});

it('re-checks the child’s membership and the guardian limit when an invitation is accepted', function () {
    [$institute, $admin] = readyInstitute();
    $existing = applicantUser('01955555555');
    $student = studentMemberOf($institute);
    $membership = InstituteMembership::query()->where('user_id', $student->id)->sole();

    actAs($this, $admin)->postJson(institutePath($institute, "/memberships/{$membership->id}/guardians"), [
        'current_password' => UserFactory::PASSWORD,
        'guardian' => ['display_name' => 'সালমা', 'phone' => '01955555555', 'relationship' => 'mother'],
    ])->assertCreated()->assertJsonPath('data.state', 'invited');
    $link = GuardianStudentLink::query()->sole();

    $membership->forceFill(['status' => MembershipStatus::Suspended])->save();
    actAs($this, $existing)->postJson("/api/v1/guardian-links/{$link->id}/accept", ['version' => 1])->assertStatus(422)->assertJsonPath('code', 'guardian_link.student_unavailable');

    $membership->forceFill(['status' => MembershipStatus::Active])->save();
    foreach (['01911111111', '01922222222', '01933333333', '01944444444'] as $index => $phone) {
        guardianLinkFor(guardianUser($phone), $student, $institute, ['is_primary' => $index === 0]);
    }

    $this->postJson("/api/v1/guardian-links/{$link->id}/accept", ['version' => 1])->assertStatus(422)->assertJsonPath('code', 'guardian_link.guardian_limit_reached');
    expect($link->refresh()->status)->toBe(GuardianLinkStatus::PendingGuardianAcceptance);
});

it('never attaches mixed new and existing identifiers, and creates nothing', function (array $guardian) {
    [$institute, $admin] = readyInstitute();
    UserFactory::new()->withIdentity(IdentityType::Email, 'salma@example.com')->create();
    applicantUser('01966666666');
    $users = User::query()->count();

    createStudentAccountVia(actAs($this, $admin), $institute, ['guardian' => ['display_name' => 'সালমা', 'relationship' => 'mother', ...$guardian]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('guardian.phone');

    expect(User::query()->count())->toBe($users)
        ->and(GuardianStudentLink::query()->count())->toBe(0)
        ->and(InstituteMembership::query()->whereHas('roles', fn ($role) => $role->where('key', 'student'))->count())->toBe(0);
})->with([
    'a new phone with an existing email' => [['phone' => '01955555555', 'email' => 'salma@example.com']],
    'identifiers of two different accounts' => [['phone' => '01966666666', 'email' => 'salma@example.com']],
]);

it('refuses the admin as a guardian and refuses supplied passwords or usernames', function (array $body, string $expectation) {
    [$institute, $admin] = readyInstitute();

    $response = createStudentAccountVia(actAs($this, $admin), $institute, $body);

    $expectation === 'self'
        ? $response->assertForbidden()->assertJsonPath('code', 'guardian_link.self_review_forbidden')
        : $response->assertStatus(422)->assertJsonValidationErrors($expectation);

    expect(GuardianStudentLink::query()->count())->toBe(0);
})->with([
    'the admin’s own phone' => [['guardian' => ['display_name' => 'আমি', 'phone' => '01811111111', 'relationship' => 'father']], 'self'],
    'a password' => [['password' => 'chosen by admin'], 'password'],
    'a username' => [['username' => 'schosen1'], 'username'],
    'a role' => [['role' => 'institute_admin'], 'role'],
]);

it('reissues only an unused institute-created student account, under its own permission', function () {
    [$institute, $admin] = readyInstitute();
    $response = createStudentAccountVia(actAs($this, $admin), $institute)->assertCreated();
    $membership = InstituteMembership::query()->findOrFail($response->json('data.membership.id'));
    $path = institutePath($institute, "/memberships/{$membership->id}/temporary-password");

    $this->getJson(institutePath($institute, '/memberships'))->assertOk()->assertJsonFragment(['id' => $membership->id, 'temporary_password_reissuable' => true]);

    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.student_credentials.reissue');
    $this->postJson($path, ['current_password' => UserFactory::PASSWORD])->assertForbidden();

    grantRolePermission(RoleKey::InstituteAdmin, 'institute.student_credentials.reissue');
    $this->postJson($path, ['current_password' => UserFactory::PASSWORD])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    // A multi-role account never qualifies merely because it also has the Student role.
    app(AssignInstituteRole::class)->handle($membership, RoleKey::Instructor, $admin);
    $this->postJson($path, ['current_password' => UserFactory::PASSWORD])->assertStatus(409);
});

it('never reissues a passwordless child from a guardian application or an account with other relationships', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    [$child] = approvedChildFor($guardian, $institute, $admin);
    $childMembership = InstituteMembership::query()->where('user_id', $child->id)->sole();

    $response = createStudentAccountVia(actAs($this, $admin), $institute)->assertCreated();
    $membership = InstituteMembership::query()->findOrFail($response->json('data.membership.id'));
    $student = $membership->user;
    guardianLinkFor($student, studentMemberOf($institute, 'ssibling1'), $institute, ['is_primary' => true]);

    $this->postJson(institutePath($institute, "/memberships/{$childMembership->id}/temporary-password"), ['current_password' => UserFactory::PASSWORD])
        ->assertStatus(409)->assertJsonPath('code', 'student_account.temporary_password_unavailable');
    $this->postJson(institutePath($institute, "/memberships/{$membership->id}/temporary-password"), ['current_password' => UserFactory::PASSWORD])
        ->assertStatus(409);

    expect($child->refresh()->password)->toBeNull();
});

it('lists each student member’s verified guardians of this institute only to viewers of guardian links', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $withGuardians = studentMemberOf($institute, 'scount01');
    $withoutGuardians = studentMemberOf($institute, 'scount02');
    guardianLinkFor(guardianUser('01911111111'), $withGuardians, $institute, ['is_primary' => true]);
    guardianLinkFor(guardianUser('01922222222'), $withGuardians, $institute);
    guardianLinkFor(guardianUser('01933333333'), $withGuardians, $institute, ['status' => 'pending_guardian_acceptance', 'verified_at' => null]);
    guardianLinkFor(guardianUser('01944444444'), $withGuardians, $institute, ['status' => 'revoked', 'revoked_at' => now()]);
    guardianLinkFor(guardianUser('01955555555'), $withGuardians, $other);

    $rows = collect(actAs($this, $admin)->getJson(institutePath($institute, '/memberships'))->assertOk()->json('data'))->keyBy(fn (array $row) => $row['user']['id']);

    expect($rows[$withGuardians->id]['verified_guardians'])->toBe(2)
        ->and($rows[$withoutGuardians->id]['verified_guardians'])->toBe(0)
        ->and(array_key_exists('verified_guardians', $rows[$admin->id]))->toBeFalse();

    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.guardian_links.view');

    $rows = collect($this->getJson(institutePath($institute, '/memberships'))->assertOk()->json('data'));

    expect($rows->contains(fn (array $row) => array_key_exists('verified_guardians', $row)))->toBeFalse();
});

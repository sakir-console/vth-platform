<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/**
 * @return array{0: User, 1: InstituteMembership, 2: string}
 */
function adminCreatedInstructor(TestCase $test, Institute $institute, User $admin, string $phone = '01922222222'): array
{
    $response = createInstructorAccount(actAs($test, $admin), $institute, ['phone' => $phone])->assertCreated();
    $membership = InstituteMembership::query()->findOrFail($response->json('data.membership.id'));

    return [$membership->user, $membership, (string) $response->json('data.credentials.temporary_password')];
}

/**
 * @param  array<string, mixed>  $body
 */
function reissueTemporaryPassword(TestCase $test, Institute $institute, InstituteMembership $membership, array $body = []): TestResponse
{
    return $test->postJson(institutePath($institute, "/memberships/{$membership->id}/temporary-password"), ['current_password' => UserFactory::PASSWORD, ...$body]);
}

function reissuableFlag(TestCase $test, Institute $institute, InstituteMembership $membership): bool
{
    return collect($test->getJson(institutePath($institute, '/memberships'))->assertOk()->json('data'))
        ->firstWhere('id', $membership->id)['temporary_password_reissuable'];
}

it('replaces an unused temporary password and ends the account’s sessions and tokens', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership, $old] = adminCreatedInstructor($this, $institute, $admin);
    $teacher->createToken('Phone');
    $this->travel(80)->hours();

    $adminMembership = InstituteMembership::query()->where('user_id', $admin->id)->sole();
    expect(reissuableFlag(actAs($this, $admin), $institute, $membership))->toBeTrue()
        ->and(reissuableFlag($this, $institute, $adminMembership))->toBeFalse();

    $response = reissueTemporaryPassword($this, $institute, $membership)->assertOk();
    $new = (string) $response->json('data.credentials.temporary_password');
    $teacher->refresh();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($new)->toHaveLength(16)->not->toBe($old)
        ->and(Hash::check($new, (string) $teacher->password))->toBeTrue()
        ->and(Hash::check($old, (string) $teacher->password))->toBeFalse()
        ->and($teacher->must_change_password)->toBeTrue()
        ->and($teacher->password_changed_at)->toBeNull()
        ->and($teacher->temporary_password_expires_at?->isFuture())->toBeTrue()
        ->and($teacher->tokens()->count())->toBe(0)
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain($new)
        ->and(AuditLog::query()->where('event', 'instructor_account.temporary_password_reissued')->sole()->subject_id)->toBe($teacher->id);
});

it('never overwrites a password the person chose, nor an account with any other relationship', function (Closure $change) {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = adminCreatedInstructor($this, $institute, $admin);
    $change($teacher, $membership, $admin);
    $hash = $teacher->refresh()->password;

    reissueTemporaryPassword(actAs($this, $admin), $institute, $membership)
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_account.temporary_password_unavailable');

    expect($teacher->refresh()->password)->toBe($hash)
        ->and(AuditLog::query()->where('event', 'instructor_account.temporary_password_reissued')->exists())->toBeFalse();

    if ($membership->refresh()->status === MembershipStatus::Active) {
        expect(reissuableFlag($this, $institute, $membership))->toBeFalse();
    }
})->with([
    'the person chose a password' => [fn (User $teacher) => $teacher->forceFill(['password' => 'chosen by the teacher', 'must_change_password' => false, 'password_changed_at' => now(), 'temporary_password_expires_at' => null])->save()],
    'a password change is recorded' => [fn (User $teacher) => $teacher->forceFill(['password_changed_at' => now()])->save()],
    'no change is required any more' => [fn (User $teacher) => $teacher->forceFill(['must_change_password' => false])->save()],
    'the account is suspended' => [fn (User $teacher) => $teacher->forceFill(['status' => AccountStatus::Suspended])->save()],
    'the membership is suspended' => [fn (User $teacher, InstituteMembership $membership) => $membership->forceFill(['status' => MembershipStatus::Suspended])->save()],
    'a membership of another institute' => [fn (User $teacher) => memberOf($teacher, readyInstitute('01833333333', '3003')[0], RoleKey::Instructor)],
    'a later instructor application' => [fn (User $teacher) => instructorApplicationFor($teacher, readyInstitute('01833333333', '3003')[0])],
    'an institute application' => [fn (User $teacher) => applicationFor($teacher)],
    'a revoked platform role' => [fn (User $teacher) => (new PlatformRoleAssignment)->forceFill(['user_id' => $teacher->id, 'role_id' => Role::query()->where('key', 'global_admin')->value('id'), 'granted_at' => now(), 'revoked_at' => now()])->save()],
    'another role on the membership' => [fn (User $teacher, InstituteMembership $membership, User $admin) => app(AssignInstituteRole::class)->handle($membership, RoleKey::InstituteAdmin, $admin)],
]);

it('needs its own permission, separate from account creation', function () {
    [$institute, $admin] = readyInstitute();
    [, $membership] = adminCreatedInstructor($this, $institute, $admin);

    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.instructor_credentials.reissue');
    reissueTemporaryPassword(actAs($this, $admin), $institute, $membership)->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    expect(reissuableFlag($this, $institute, $membership))->toBeFalse();
    createInstructorAccount($this, $institute, ['phone' => '01933333333'])->assertCreated();

    grantRolePermission(RoleKey::InstituteAdmin, 'institute.instructor_credentials.reissue');
    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.instructor_accounts.create');
    createInstructorAccount(actAs($this, $admin), $institute, ['phone' => '01944444444'])->assertForbidden();
    reissueTemporaryPassword($this, $institute, $membership)->assertOk();
});

it('confirms the admin’s password and keeps memberships inside their institute', function () {
    [$institute, $admin] = readyInstitute();
    [$other, $otherAdmin] = readyInstitute('01822222222', '2002');
    [$teacher, $membership] = adminCreatedInstructor($this, $other, $otherAdmin);
    $hash = $teacher->refresh()->password;

    reissueTemporaryPassword(actAs($this, $admin), $institute, $membership)->assertNotFound();
    reissueTemporaryPassword($this, $other, $membership)->assertNotFound();
    reissueTemporaryPassword(actAs($this, $otherAdmin), $other, $membership, ['current_password' => 'wrong password'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'auth.current_password_incorrect');
    reissueTemporaryPassword($this, $other, InstituteMembership::query()->where('user_id', $otherAdmin->id)->sole())->assertStatus(409);
    reissueTemporaryPassword($this, $other, $membership, ['password' => 'chosen by the admin'])->assertStatus(422)->assertJsonValidationErrors('password');

    expect($teacher->refresh()->password)->toBe($hash);
});

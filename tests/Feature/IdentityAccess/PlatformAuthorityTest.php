<?php

/*
| PlatformAuthority (Phase 3, spec §4.3): the in-transaction re-check of a
| platform writer's actor, against vth_platform_test with committed data
| (CommittedTestData), so a second connection can commit a revocation or a
| suspension first, or hold the rows the re-check reads with shared locks.
*/

require_once __DIR__.'/../../Helpers/ContentStaff.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

function authorityRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

/**
 * A valid content-staff creation body, the write guarded by the re-check.
 *
 * @return array<string, mixed>
 */
function authorityStaffBody(): array
{
    return [
        'current_password' => UserFactory::PASSWORD,
        'display_name' => 'পরীক্ষামূলক লেখক',
        'email' => 'writer@example.com',
        'roles' => ['content_author'],
    ];
}

function authorityRecheck(User $actor, PermissionKey ...$anyOf): User
{
    return DB::transaction(fn (): User => app(PlatformAuthority::class)->recheck($actor, ...$anyOf));
}

it('sees a revocation committed by another connection before the re-check, whatever PlatformAccess cached', function () {
    $admin = globalAdmin();
    $access = app(PlatformAccess::class);

    expect($access->has($admin, PermissionKey::PlatformContentStaffManage))->toBeTrue()
        ->and(authorityRecheck($admin, PermissionKey::PlatformContentStaffManage)->id)->toBe($admin->id);

    $race = authorityRace();
    $race->table('platform_role_assignments')->where('user_id', $admin->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
    $race->commit();

    // The per-instance cache still answers yes; the authority reads afresh.
    expect($access->has($admin, PermissionKey::PlatformContentStaffManage))->toBeTrue()
        ->and(fn () => authorityRecheck($admin, PermissionKey::PlatformContentStaffManage))->toThrow(AuthorizationException::class);

    actAs($this, $admin)->postJson('/api/v1/admin/content-staff', authorityStaffBody())
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');

    expect(User::query()->count())->toBe(1);
});

it('accepts any one of the listed permissions and refuses when none is held', function () {
    $author = contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');

    expect(authorityRecheck($author, PermissionKey::PlatformContentReview, PermissionKey::PlatformContentAuthor)->id)->toBe($author->id)
        ->and(fn () => authorityRecheck($author, PermissionKey::PlatformContentReview, PermissionKey::PlatformContentStaffManage))->toThrow(AuthorizationException::class)
        // An institute permission is never satisfied by a platform role.
        ->and(fn () => authorityRecheck($author, PermissionKey::InstituteAssignedContentView))->toThrow(AuthorizationException::class);
});

it('answers 409 when another connection holds the actor assignment for update beyond the lock wait', function () {
    $admin = globalAdmin();
    $assignment = PlatformRoleAssignment::query()->where('user_id', $admin->id)->sole();

    $race = authorityRace();
    $race->table('platform_role_assignments')->where('id', $assignment->id)->lockForUpdate()->first();
    $race->table('platform_role_assignments')->where('id', $assignment->id)->update(['revoked_at' => now(), 'updated_at' => now()]);

    // The request's gate reads the committed state; the re-check waits for the lock.
    actAs($this, $admin)->postJson('/api/v1/admin/content-staff', authorityStaffBody())
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    expect(User::query()->count())->toBe(1);

    $race->commit();

    $this->postJson('/api/v1/admin/content-staff', authorityStaffBody())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    expect(User::query()->count())->toBe(1);
});

it('refuses an account suspended during the request with auth.account_suspended', function () {
    $admin = globalAdmin();

    $race = authorityRace();
    $race->table('users')->where('id', $admin->id)->lockForUpdate()->first();
    $race->table('users')->where('id', $admin->id)->update(['status' => AccountStatus::Suspended->value, 'updated_at' => now()]);

    // Still active for the middleware; the re-check waits for the user row.
    actAs($this, $admin)->postJson('/api/v1/admin/content-staff', authorityStaffBody())
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    // The in-memory actor is still active; the locked row is not.
    expect($admin->status)->toBe(AccountStatus::Active);

    try {
        authorityRecheck($admin, PermissionKey::PlatformContentStaffManage);
        $this->fail('The suspended account passed the re-check.');
    } catch (RefusedRequest $refused) {
        expect($refused->errorCode())->toBe(ApiErrorCode::AccountSuspended)
            ->and($refused->status())->toBe(403);
    }

    expect(User::query()->count())->toBe(1);
});

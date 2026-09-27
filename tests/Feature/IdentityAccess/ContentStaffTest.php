<?php

/*
| Content-staff accounts (Phase 3, spec §4.4): creation by a Global Admin,
| role changes pinned to a revision, the identical refusal for every
| ineligible target, revocation effects and the list.
*/

require_once __DIR__.'/../../Helpers/ContentStaff.php';
require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Http\Requests\CreateContentStaffRequest;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

const STAFF_URL = '/api/v1/admin/content-staff';

const MEMBER_STRUCTURE = ['user_id', 'display_name', 'email', 'account_status', 'awaiting_first_sign_in', 'roles' => ['*' => ['key', 'granted_at', 'granted_by']], 'revision', 'created_at'];

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function staffPayload(array $overrides = []): array
{
    return [
        'current_password' => UserFactory::PASSWORD,
        'display_name' => 'পরীক্ষামূলক লেখক',
        'email' => 'writer@example.com',
        'roles' => ['content_author'],
        'locale' => 'bn',
        ...$overrides,
    ];
}

function staffRevision(User $user): string
{
    return ContentStaffRevision::of(ContentStaffRevision::assignments([$user->id])->get());
}

/**
 * @param  array<string, bool>  $changes
 */
function changeRoles(TestCase $test, User $admin, string $userId, array $changes, ?string $revision = null, ?string $password = null): TestResponse
{
    return actAs($test, $admin)->patchJson(STAFF_URL.'/'.$userId, [
        'current_password' => $password ?? UserFactory::PASSWORD,
        'revision' => $revision ?? ContentStaffRevision::EMPTY,
        'changes' => $changes,
    ]);
}

/**
 * Issues an API token by signing in with an email identifier.
 *
 * @param  list<string>  $abilities
 */
function staffToken(string $email, array $abilities): string
{
    app('auth')->forgetGuards();

    return test()->withoutToken()
        ->postJson('/api/v1/auth/tokens', ['identifier' => $email, 'password' => UserFactory::PASSWORD, 'login_mode' => 'phone_or_email', 'device_name' => 'Phone', 'abilities' => $abilities])
        ->assertCreated()
        ->json('data.token');
}

function withStaffToken(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

// ---------------------------------------------------------------- creation

it('creates a content-staff account with a one-time temporary password', function () {
    $admin = globalAdmin();

    $response = actAs($this, $admin)->postJson(STAFF_URL, staffPayload(['roles' => ['content_author', 'content_reviewer'], 'email' => ' Writer@Example.COM ']))
        ->assertCreated()
        ->assertExactJsonStructure(['data' => ['member' => MEMBER_STRUCTURE, 'credentials' => ['temporary_password', 'expires_at']]])
        ->assertJsonPath('data.member.display_name', 'পরীক্ষামূলক লেখক')
        ->assertJsonPath('data.member.email', 'wr•••@e•••.com')
        ->assertJsonPath('data.member.account_status', 'active')
        ->assertJsonPath('data.member.awaiting_first_sign_in', true)
        ->assertJsonPath('data.member.roles.0.key', 'content_author')
        ->assertJsonPath('data.member.roles.1.key', 'content_reviewer')
        ->assertJsonPath('data.member.roles.0.granted_by', ['id' => $admin->id, 'display_name' => 'Global Admin']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $password = $response->json('data.credentials.temporary_password');
    $user = User::query()->findOrFail($response->json('data.member.user_id'));
    $identity = UserIdentity::query()->where('user_id', $user->id)->sole();

    expect($password)->toHaveLength(16)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->password_changed_at)->toBeNull()
        ->and($user->temporary_password_expires_at->diffInMinutes(now()->addHours(72), true))->toBeLessThan(2)
        ->and($response->json('data.credentials.expires_at'))->toBe($user->temporary_password_expires_at->toIso8601String())
        ->and($identity->type)->toBe(IdentityType::Email)
        ->and($identity->identifier)->toBe('writer@example.com')
        ->and($identity->is_primary)->toBeTrue()
        ->and($identity->verified_at)->toBeNull()
        ->and(PlatformRoleAssignment::query()->where('user_id', $user->id)->pluck('granted_by_user_id')->unique()->all())->toBe([$admin->id])
        ->and($response->json('data.member.revision'))->toBe(staffRevision($user));

    // Audited: the account first, then one grant per role; never the password or the email.
    $logs = AuditLog::query()->where('subject_id', $user->id)->orderBy('occurred_at')->orderBy('id')->get();

    expect($logs->pluck('event')->all())->toBe(['content_staff.account_created', 'platform_role.granted', 'platform_role.granted'])
        ->and($logs[0]->properties)->toBe(['identity_types' => ['email']])
        ->and($logs->pluck('properties.role')->filter()->values()->all())->toBe(['content_author', 'content_reviewer'])
        ->and(AuditLog::query()->get()->toJson())->not->toContain($password)->not->toContain('writer@example.com');

    // Returned once: the list never shows it again.
    $list = $this->getJson(STAFF_URL.'?status=all')->assertOk();
    expect($list->getContent())->not->toContain($password);
});

it('refuses a wrong current password and creates nothing', function () {
    actAs($this, globalAdmin())->postJson(STAFF_URL, staffPayload(['current_password' => 'not my password']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.current_password_incorrect');

    expect(User::query()->count())->toBe(1)
        ->and(PlatformRoleAssignment::query()->count())->toBe(1)
        ->and(UserIdentity::query()->where('identifier', 'writer@example.com')->exists())->toBeFalse();
});

it('refuses an email that already belongs to any account, audits the refusal and leaves the account untouched', function () {
    $existing = accountWith(IdentityType::Email, 'writer@example.com');
    $hash = $existing->refresh()->password;

    actAs($this, globalAdmin())->postJson(STAFF_URL, staffPayload(['email' => 'WRITER@example.com']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonPath('errors.email.0', __('content_staff.email_unavailable'));

    $refused = AuditLog::query()->where('event', 'content_staff.account_refused')->sole();

    expect($refused->subject_type)->toBe('user')
        ->and($refused->subject_id)->toBeNull()
        ->and($refused->properties)->toBe(['identity_types' => ['email']])
        ->and(AuditLog::query()->where('event', 'content_staff.account_created')->exists())->toBeFalse()
        ->and(User::query()->count())->toBe(2)
        ->and($existing->refresh()->password)->toBe($hash)
        ->and($existing->must_change_password)->toBeFalse()
        ->and(PlatformRoleAssignment::query()->where('user_id', $existing->id)->exists())->toBeFalse();
});

it('refuses roles other than the content roles', function (array $roles, string $field) {
    actAs($this, globalAdmin())->postJson(STAFF_URL, staffPayload(['roles' => $roles]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(User::query()->count())->toBe(1);
})->with([
    'global admin' => [['global_admin'], 'roles.0'],
    'institute admin' => [['content_author', 'institute_admin'], 'roles.1'],
    'duplicates' => [['content_author', 'content_author'], 'roles.0'],
    'none' => [[], 'roles'],
    'an object' => [['a' => 'content_author'], 'roles'],
]);

it('refuses prohibited fields', function (string $field) {
    actAs($this, globalAdmin())->postJson(STAFF_URL, staffPayload([$field => 'x']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(User::query()->count())->toBe(1);
})->with(CreateContentStaffRequest::PROHIBITED);

it('validates the name, email and locale', function (array $overrides, string $field) {
    actAs($this, globalAdmin())->postJson(STAFF_URL, staffPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'short name' => [['display_name' => '  a  '], 'display_name'],
    'long name' => [['display_name' => str_repeat('ক', 101)], 'display_name'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'unknown locale' => [['locale' => 'fr'], 'locale'],
]);

it('refuses staff management to content staff and to tokens without platform:write', function () {
    $author = contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');
    $target = contentStaffUser([RoleKey::ContentAuthor], 'target@example.com');

    actAs($this, $author)->getJson(STAFF_URL)->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->postJson(STAFF_URL, staffPayload())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    changeRoles($this, $author, $target->id, ['content_reviewer' => true], staffRevision($target))->assertForbidden();

    globalAdmin();
    $token = staffToken('admin@example.com', ['platform:read']);

    withStaffToken($token)->getJson(STAFF_URL)->assertOk();
    withStaffToken($token)->postJson(STAFF_URL, staffPayload())->assertForbidden();
    withStaffToken($token)->patchJson(STAFF_URL.'/'.$target->id, ['current_password' => UserFactory::PASSWORD, 'revision' => staffRevision($target), 'changes' => ['content_reviewer' => true]])->assertForbidden();

    expect(User::query()->count())->toBe(3)
        ->and(PlatformRoleAssignment::query()->count())->toBe(3);
});

it('limits account creation to 20 per hour per Global Admin', function () {
    expect(config('vth.content_staff.accounts_per_hour'))->toBe(20);

    actAs($this, globalAdmin());

    for ($i = 0; $i < 20; $i++) {
        $this->postJson(STAFF_URL, [])->assertUnprocessable();
    }

    $this->postJson(STAFF_URL, staffPayload())->assertStatus(429)->assertJsonPath('code', 'http.rate_limited');
    $this->getJson(STAFF_URL)->assertOk();
});

// ------------------------------------------------------------ role changes

it('changes roles pinned to the revision and refuses a stale revision with the current one', function () {
    $admin = globalAdmin();
    $staff = contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');
    $before = staffRevision($staff);

    $response = changeRoles($this, $admin, $staff->id, ['content_reviewer' => true], $before)
        ->assertOk()
        ->assertExactJsonStructure(['data' => MEMBER_STRUCTURE])
        ->assertJsonPath('data.roles.0.key', 'content_author')
        ->assertJsonPath('data.roles.1.key', 'content_reviewer')
        ->assertJsonPath('data.roles.1.granted_by.id', $admin->id);

    $after = $response->json('data.revision');

    expect($after)->not->toBe($before)->toBe(staffRevision($staff));

    changeRoles($this, $admin, $staff->id, ['content_author' => false], $before)
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('revision', $after);

    changeRoles($this, $admin, $staff->id, ['content_author' => false], $after)
        ->assertOk()
        ->assertJsonCount(1, 'data.roles')
        ->assertJsonPath('data.roles.0.key', 'content_reviewer');

    $revoked = PlatformRoleAssignment::query()->where('user_id', $staff->id)->whereNotNull('revoked_at')->sole();

    expect($revoked->revoked_by_user_id)->toBe($admin->id)
        ->and(AuditLog::query()->where('subject_id', $staff->id)->orderBy('occurred_at')->orderBy('id')->get()->map(fn (AuditLog $log) => [$log->event, $log->properties['role'] ?? null])->all())
        ->toBe([['platform_role.granted', 'content_reviewer'], ['platform_role.revoked', 'content_author']])
        // Still a reviewer: the account keeps its sessions and tokens.
        ->and(AuditLog::query()->where('event', 'content_staff.access_revoked')->exists())->toBeFalse();
});

it('uses the empty-set constant for an account without content-role rows', function () {
    expect(ContentStaffRevision::EMPTY)->toBe(hash('sha256', '[]'))
        ->and(ContentStaffRevision::of(collect()))->toBe(ContentStaffRevision::EMPTY);
});

it('answers a wrong current password identically for an unknown and a valid target', function () {
    $admin = globalAdmin();
    $staff = contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');

    $unknown = changeRoles($this, $admin, strtolower((string) Str::ulid()), ['content_reviewer' => true], null, 'wrong password')->assertUnprocessable();
    $valid = changeRoles($this, $admin, $staff->id, ['content_reviewer' => true], staffRevision($staff), 'wrong password')->assertUnprocessable();

    expect($unknown->json('code'))->toBe('auth.current_password_incorrect')
        ->and($valid->json())->toBe($unknown->json())
        ->and(PlatformRoleAssignment::query()->where('user_id', $staff->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'platform_role.change_refused')->exists())->toBeFalse();
});

it('gives every ineligible target the identical refusal and audits it after the rollback', function () {
    $admin = globalAdmin();
    [$institute, $instituteAdmin] = readyInstitute();
    [$instructor] = instructorMember($institute);
    $student = studentMemberOf($institute);
    $unrelated = accountWith(IdentityType::Email, 'someone@example.com');
    $otherAdmin = globalAdmin('other-admin@example.com');

    $suspended = contentStaffUser([RoleKey::ContentAuthor], 'suspended@example.com');
    $suspended->forceFill(['status' => AccountStatus::Suspended])->save();

    $member = contentStaffUser([RoleKey::ContentAuthor], 'member@example.com');
    memberOf($member, $institute, RoleKey::Instructor);

    $applicant = contentStaffUser([RoleKey::ContentAuthor], 'applicant@example.com');
    instructorApplicationFor($applicant, $institute);

    $targets = [
        'unknown' => strtolower((string) Str::ulid()),
        'self' => $admin->id,
        'another Global Admin' => $otherAdmin->id,
        'institute admin' => $instituteAdmin->id,
        'instructor' => $instructor->id,
        'student' => $student->id,
        'unrelated' => $unrelated->id,
        'suspended staff (grant)' => $suspended->id,
        'staff with a membership (grant)' => $member->id,
        'staff with an instructor application (grant)' => $applicant->id,
    ];
    $bodies = [];

    foreach ($targets as $label => $id) {
        $revision = User::query()->whereKey($id)->exists() ? staffRevision(User::query()->findOrFail($id)) : ContentStaffRevision::EMPTY;
        $bodies[$label] = changeRoles($this, $admin, $id, ['content_reviewer' => true], $revision)->assertUnprocessable()->json();
    }

    foreach ($bodies as $label => $body) {
        expect($body)->toBe(['message' => __('api.errors.platform_role_target_ineligible'), 'code' => 'platform_role.target_ineligible'], $label);
    }

    $refusals = AuditLog::query()->where('event', 'platform_role.change_refused')->orderBy('occurred_at')->orderBy('id')->get();

    expect($refusals->pluck('subject_id')->all())->toBe(array_values($targets))
        ->and($refusals->pluck('properties')->filter()->all())->toBe([])
        ->and($refusals->pluck('subject_type')->unique()->all())->toBe(['user'])
        ->and(PlatformRoleAssignment::query()->whereNotNull('revoked_at')->exists())->toBeFalse()
        ->and(PlatformRoleAssignment::query()->where('user_id', $suspended->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'platform_role.granted')->exists())->toBeFalse();
});

it('lets a suspended staff account lose its roles', function () {
    $admin = globalAdmin();
    $staff = contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], 'suspended@example.com');
    $staff->forceFill(['status' => AccountStatus::Suspended])->save();

    changeRoles($this, $admin, $staff->id, ['content_author' => false, 'content_reviewer' => false], staffRevision($staff))
        ->assertOk()
        ->assertJsonPath('data.account_status', 'suspended')
        ->assertJsonPath('data.roles', []);

    expect(PlatformRoleAssignment::query()->where('user_id', $staff->id)->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'content_staff.access_revoked')->where('subject_id', $staff->id)->exists())->toBeTrue();
});

// ------------------------------------------------------- revocation effects

it('signs out an author-only account whose last role is revoked, and a re-grant never revives an old token', function () {
    config(['session.driver' => 'database']);
    $admin = globalAdmin();
    $author = contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');
    $token = staffToken('author@example.com', ['platform:read', 'platform:write']);
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $author->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()]);

    withStaffToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.roles.0.key', 'content_author');

    $revision = changeRoles($this, $admin, $author->id, ['content_author' => false], staffRevision($author))->assertOk()->json('data.revision');

    expect($author->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $author->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'content_staff.access_revoked')->sole()->subject_id)->toBe($author->id);

    withStaffToken($token)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');

    changeRoles($this, $admin, $author->id, ['content_author' => true], $revision)->assertOk()->assertJsonPath('data.roles.0.key', 'content_author');

    withStaffToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    expect(AuditLog::query()->where('event', 'content_staff.access_revoked')->count())->toBe(1);
});

it('keeps the token of a dual account that loses only the author role, which then holds reviewer permissions only', function () {
    $admin = globalAdmin();
    $dual = contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], 'dual@example.com');
    $token = staffToken('dual@example.com', ['platform:read', 'platform:write']);

    changeRoles($this, $admin, $dual->id, ['content_author' => false], staffRevision($dual))->assertOk();

    withStaffToken($token)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.roles', [['key' => 'content_reviewer', 'scope' => 'platform']])
        ->assertJsonPath('data.permissions.0.keys', ['platform.content.review', 'platform.content.view', 'platform.curriculum.review', 'platform.curriculum.view']);

    // The authority every author write uses refuses; a read permission still passes.
    DB::transaction(function () use ($dual): void {
        expect(fn () => app(PlatformAuthority::class)->recheck($dual, PermissionKey::PlatformContentAuthor))->toThrow(AuthorizationException::class)
            ->and(fn () => app(PlatformAuthority::class)->recheck($dual, PermissionKey::PlatformCurriculumAuthor))->toThrow(AuthorizationException::class)
            ->and(app(PlatformAuthority::class)->recheck($dual, PermissionKey::PlatformContentView)->id)->toBe($dual->id);
    });

    expect($dual->tokens()->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'content_staff.access_revoked')->exists())->toBeFalse();
});

// ------------------------------------------------------------------- list

it('lists only content-staff accounts with masked emails and first sign-in state', function () {
    $admin = globalAdmin();
    actAs($this, $admin)->postJson(STAFF_URL, staffPayload(['email' => 'new.writer@example.com']))->assertCreated();
    $reviewer = contentStaffUser([RoleKey::ContentReviewer], 'reviewer@example.com');
    $former = contentStaffUser([RoleKey::ContentAuthor], 'former@example.com');
    changeRoles($this, $admin, $former->id, ['content_author' => false], staffRevision($former))->assertOk();
    accountWith(IdentityType::Email, 'someone@example.com');
    globalAdmin('other-admin@example.com');

    $active = actAs($this, $admin)->getJson(STAFF_URL)
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => MEMBER_STRUCTURE], 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to']])
        ->assertJsonPath('meta.total', 2);

    $rows = collect($active->json('data'))->keyBy('email');

    expect($rows->keys()->sort()->values()->all())->toBe(['ne•••@e•••.com', 're•••@e•••.com'])
        ->and($rows['ne•••@e•••.com']['awaiting_first_sign_in'])->toBeTrue()
        ->and($rows['re•••@e•••.com']['awaiting_first_sign_in'])->toBeFalse()
        ->and($rows['re•••@e•••.com']['user_id'])->toBe($reviewer->id)
        ->and($active->getContent())->not->toContain('reviewer@example.com');

    $this->getJson(STAFF_URL.'?status=revoked')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.user_id', $former->id)->assertJsonPath('data.0.roles', []);
    $this->getJson(STAFF_URL.'?status=all')->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson(STAFF_URL.'?status=all&q=Content')->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson(STAFF_URL.'?status=everyone')->assertUnprocessable()->assertJsonValidationErrors(['status']);
    $this->getJson(STAFF_URL.'?per_page=51')->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
});

it('routes only a ULID staff id to the role change', function () {
    $route = app('router')->getRoutes()->getByName('api.v1.admin.content-staff.update');
    $matches = fn (string $id): bool => $route->matches(Request::create(STAFF_URL.'/'.$id, 'PATCH'));

    expect($matches(strtolower((string) Str::ulid())))->toBeTrue()
        ->and($matches((string) Str::ulid()))->toBeTrue()
        ->and($matches('not-a-ulid'))->toBeFalse()
        ->and($matches('81234567890123456789012345'))->toBeFalse();

    // Never reaches the controller: no Form Request, no lookup.
    actAs($this, globalAdmin())->patchJson(STAFF_URL.'/not-a-ulid', [])->assertStatus(405);
    expect(AuditLog::query()->where('event', 'platform_role.change_refused')->exists())->toBeFalse();
});

it('issues platform abilities to content staff', function () {
    contentStaffUser([RoleKey::ContentAuthor], 'author@example.com');

    $token = staffToken('author@example.com', ['platform:read', 'platform:write']);

    expect(PersonalAccessToken::findToken($token)->abilities)->toContain('platform:read', 'platform:write');
});

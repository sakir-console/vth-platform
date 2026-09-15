<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Support\Audit\AuditLog;
use App\Support\Console\InteractiveTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

function terminal(object $test, bool $interactive): void
{
    app()->instance(InteractiveTerminal::class, new class($interactive) extends InteractiveTerminal
    {
        public function __construct(private readonly bool $interactive) {}

        public function isInteractive(): bool
        {
            return $this->interactive;
        }
    });
}

/**
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: string, 2: string|null}
 */
function bootstrapGlobalAdmin(array $options = []): array
{
    $exit = Artisan::call('vth:platform:bootstrap-global-admin', ['--email' => 'Admin@Example.com', '--no-interaction' => true, ...$options]);
    $output = Artisan::output();
    preg_match('/^\s{2}([A-Za-z0-9]{24})\s*$/m', $output, $match);

    return [$exit, $output, $match[1] ?? null];
}

beforeEach(function () {
    terminal($this, true);
});

it('creates the first Global Admin with a hashed, short-lived temporary password', function () {
    Log::spy();

    [$exit, , $password] = bootstrapGlobalAdmin(['--name' => 'Platform Owner']);

    expect($exit)->toBe(0)->and($password)->toBeString();

    $identity = UserIdentity::query()->where('type', IdentityType::Email)->where('identifier', 'admin@example.com')->sole();
    $user = User::query()->findOrFail($identity->user_id);

    expect(Hash::check((string) $password, (string) $user->password))->toBeTrue()
        ->and($user->password)->not->toContain((string) $password)
        ->and($user->display_name)->toBe('Platform Owner')
        ->and($user->status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->password_changed_at)->toBeNull()
        ->and($user->temporary_password_expires_at?->between(now()->addHours(23), now()->addHours(25)))->toBeTrue()
        ->and($identity->verified_at)->toBeNull()
        ->and(app(PlatformAccess::class)->roles($user))->toBe([RoleKey::GlobalAdmin]);

    $audit = AuditLog::query()->where('event', 'platform.global_admin.bootstrapped')->sole();

    expect($audit->actor_type)->toBe('console')
        ->and($audit->subject_id)->toBe($user->id)
        ->and((string) json_encode($audit->properties))->not->toContain((string) $password)->not->toContain('admin@example.com');

    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('only allows the temporary password to be changed after signing in', function () {
    [, , $password] = bootstrapGlobalAdmin();

    $this->postJson('/api/v1/auth/tokens', ['identifier' => 'admin@example.com', 'password' => $password, 'device_name' => 'Laptop', 'abilities' => ['platform:read']])
        ->assertCreated()
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.abilities', ['account:read', 'account:password']);

    $user = User::query()->whereHas('identities', fn ($query) => $query->where('identifier', 'admin@example.com'))->sole();

    $this->actingAs($user)->getJson('/api/v1/admin/institute-applications')
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.password_change_required');
});

it('changes nothing when run again for the same email', function () {
    bootstrapGlobalAdmin();
    $hash = User::query()->sole()->password;

    [$exit, $output, $password] = bootstrapGlobalAdmin();

    expect($exit)->toBe(0)
        ->and($password)->toBeNull()
        ->and($output)->toContain('Nothing was changed')
        ->and(User::query()->count())->toBe(1)
        ->and(User::query()->sole()->password)->toBe($hash)
        ->and(PlatformRoleAssignment::query()->count())->toBe(1);
});

it('refuses to create a second Global Admin', function () {
    bootstrapGlobalAdmin();

    [$exit, , $password] = bootstrapGlobalAdmin(['--email' => 'second@example.com']);

    expect($exit)->toBe(1)
        ->and($password)->toBeNull()
        ->and(UserIdentity::query()->where('identifier', 'second@example.com')->exists())->toBeFalse();
});

it('never elevates an existing account', function () {
    $existing = accountWith(IdentityType::Email, 'admin@example.com');
    $hash = $existing->password;

    [$exit, , $password] = bootstrapGlobalAdmin();

    expect($exit)->toBe(1)
        ->and($password)->toBeNull()
        ->and(PlatformRoleAssignment::query()->count())->toBe(0)
        ->and($existing->refresh()->password)->toBe($hash);
});

it('refuses to run outside an interactive terminal', function () {
    terminal($this, false);

    [$exit, , $password] = bootstrapGlobalAdmin();

    expect($exit)->toBe(1)->and($password)->toBeNull()->and(User::query()->count())->toBe(0);
});

it('requires an explicit confirmation in production', function () {
    $this->app['env'] = 'production';

    expect(bootstrapGlobalAdmin()[0])->toBe(1)
        ->and(bootstrapGlobalAdmin(['--confirm-production' => true])[0])->toBe(1)
        ->and(User::query()->count())->toBe(0);

    $this->artisan('vth:platform:bootstrap-global-admin', ['--email' => 'admin@example.com', '--confirm-production' => true])
        ->expectsConfirmation('This is the production environment. Create or change the Global Admin?', 'yes')
        ->assertExitCode(0);

    expect(User::query()->count())->toBe(1);
});

it('rejects an invalid email address', function () {
    expect(bootstrapGlobalAdmin(['--email' => 'not an email'])[0])->toBe(1)
        ->and(User::query()->count())->toBe(0);
});

it('reissues an unused temporary password and revokes existing access', function () {
    [, , $first] = bootstrapGlobalAdmin();
    $user = User::query()->sole();
    $user->createToken('old', ['account:read']);

    [$exit, , $second] = bootstrapGlobalAdmin(['--reissue-temporary-password' => true]);

    expect($exit)->toBe(0)
        ->and($second)->toBeString()->not->toBe($first)
        ->and(Hash::check((string) $second, (string) $user->refresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'platform.global_admin.temporary_password_reissued')->count())->toBe(1);
});

it('never reissues a password the Global Admin has already set', function () {
    bootstrapGlobalAdmin();
    $user = User::query()->sole();
    $user->forceFill(['must_change_password' => false, 'password_changed_at' => now(), 'temporary_password_expires_at' => null])->save();
    $hash = $user->password;

    [$exit, , $password] = bootstrapGlobalAdmin(['--reissue-temporary-password' => true]);

    expect($exit)->toBe(1)->and($password)->toBeNull()->and($user->refresh()->password)->toBe($hash);
});

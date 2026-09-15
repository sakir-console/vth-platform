<?php

use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function fixturePassword(): string
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/auth-test-accounts.json')), true, flags: JSON_THROW_ON_ERROR)['password'];
}

it('creates the deterministic test-only accounts without printing secrets', function () {
    $this->artisan('vth:testing:auth-accounts')
        ->doesntExpectOutputToContain(fixturePassword())
        ->doesntExpectOutputToContain('$2y$')
        ->assertSuccessful();

    $globalAdmin = UserIdentity::query()->where('identifier', 'global.admin@test.vth.invalid')->firstOrFail()->user;

    expect(User::query()->count())->toBe(8)
        ->and(UserIdentity::query()->whereNotNull('verified_at')->count())->toBe(0)
        ->and(app(PlatformAccess::class)->roles($globalAdmin))->toBe([RoleKey::GlobalAdmin]);

    $this->postJson('/api/v1/auth/tokens', ['identifier' => '01700000001', 'password' => fixturePassword(), 'device_name' => 'Test'])
        ->assertCreated();
});

it('is idempotent and resets accounts to their fixture state', function () {
    $this->artisan('vth:testing:auth-accounts')->assertSuccessful();

    $guardian = UserIdentity::query()->where('identifier', '+8801700000001')->firstOrFail()->user;
    $guardian->forceFill(['password' => 'changed in a test', 'status' => 'suspended'])->save();
    $guardian->createToken('left over');

    $this->artisan('vth:testing:auth-accounts')->assertSuccessful();

    $guardian->refresh();

    expect(User::query()->count())->toBe(8)
        ->and(PlatformRoleAssignment::query()->count())->toBe(1)
        ->and($guardian->status->value)->toBe('active')
        ->and($guardian->tokens()->count())->toBe(0);

    $this->postJson('/api/v1/auth/tokens', ['identifier' => '01700000001', 'password' => fixturePassword(), 'device_name' => 'Test'])
        ->assertCreated();
});

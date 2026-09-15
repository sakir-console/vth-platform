<?php

require_once __DIR__.'/../../Helpers/IdentityAccess.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

function tokenFor(object $test, string $identifier = '01712345678'): string
{
    return $test->postJson('/api/v1/auth/tokens', [...signInPayload($identifier), 'device_name' => 'Phone'])->assertCreated()->json('data.token');
}

it('returns the account with masked primary identities and separate status and verification', function () {
    $user = UserFactory::new()
        ->withIdentity(IdentityType::Phone, '01712345678')
        ->withIdentity(IdentityType::Email, 'rahim.khan@example.com')
        ->withIdentity(IdentityType::Email, 'second@example.com', primary: false)
        ->create(['display_name' => 'রহিম']);

    $response = $this->withToken(tokenFor($this))->getJson('/api/v1/me')->assertOk();

    $response
        ->assertJsonPath('data.display_name', 'রহিম')
        ->assertJsonPath('data.locale', 'bn')
        ->assertJsonPath('data.account.status', 'active')
        ->assertJsonPath('data.account.must_change_password', false)
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.contexts', [])
        ->assertJsonPath('data.identities', [
            ['type' => 'email', 'value' => 'ra•••@e•••.com', 'masked' => true, 'is_primary' => true, 'verified' => false],
            ['type' => 'phone', 'value' => '+880 17•• •••• 78', 'masked' => true, 'is_primary' => true, 'verified' => false],
        ]);

    expect($response->getContent())
        ->not->toContain('1712345678')
        ->not->toContain('rahim.khan')
        ->not->toContain('second@example.com')
        ->not->toContain('"password"')
        ->not->toContain((string) $user->password);
});

it('answers in the account language and sends Bangla as UTF-8', function () {
    accountWith(state: ['locale' => 'en']);
    $token = tokenFor($this);

    $this->withToken($token)->getJson('/api/v1/me', ['Accept-Language' => 'bn'])
        ->assertOk()->assertHeader('Content-Language', 'en');

    $this->withToken($token)->patchJson('/api/v1/me/preferences', ['locale' => 'bn'])
        ->assertOk()->assertJsonPath('data.locale', 'bn');

    $this->app['auth']->forgetGuards();

    $response = $this->withToken($token)->patchJson('/api/v1/me/preferences', ['locale' => 'fr'], ['Accept-Language' => 'en'])
        ->assertStatus(422)->assertHeader('Content-Language', 'bn');

    expect($response->getContent())->not->toContain('\u09');
});

it('ends access immediately when an account is suspended or set to pending', function (AccountStatus $status, int $httpStatus, string $code) {
    $user = accountWith();
    $token = tokenFor($this);

    $user->forceFill(['status' => $status])->save();

    $this->withToken($token)->getJson('/api/v1/me')->assertStatus($httpStatus)->assertJsonPath('code', $code);
    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'suspended' => [AccountStatus::Suspended, 403, 'auth.account_suspended'],
    'pending' => [AccountStatus::Pending, 403, 'auth.account_pending'],
    'inactive' => [AccountStatus::Inactive, 401, 'auth.unauthenticated'],
]);

it('requires authentication', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
});

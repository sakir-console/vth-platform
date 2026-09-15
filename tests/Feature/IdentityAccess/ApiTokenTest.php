<?php

require_once __DIR__.'/../../Helpers/IdentityAccess.php';

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\TokenAbility;
use App\Modules\IdentityAccess\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

function issueToken(object $test, string $identifier = '01712345678', string $device = 'Rahim’s phone'): string
{
    return $test->postJson('/api/v1/auth/tokens', [...signInPayload($identifier), 'device_name' => $device])
        ->assertCreated()
        ->json('data.token');
}

it('issues a prefixed device token once, with standard abilities and a 90-day expiry', function () {
    accountWith();

    $response = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Rahim’s phone'])->assertCreated();

    [$id, $secret] = explode('|', $response->json('data.token'), 2);
    $stored = PersonalAccessToken::query()->findOrFail((int) $id);

    expect($secret)->toStartWith('vth_')
        ->and($stored->token)->toBe(hash('sha256', $secret))
        ->and($stored->name)->toBe('Rahim’s phone')
        ->and($stored->abilities)->toBe(TokenAbility::standard())
        ->and($stored->expires_at->diffInDays(now()->addDays(90), true))->toBeLessThan(1)
        ->and($response->json('data.token_type'))->toBe('Bearer')
        ->and($response->json('data.must_change_password'))->toBeFalse();
});

it('requires a device name and gives the same credential errors as session sign-in', function () {
    accountWith();

    $this->postJson('/api/v1/auth/tokens', signInPayload())->assertStatus(422)->assertJsonValidationErrors('device_name');
    $this->postJson('/api/v1/auth/tokens', [...signInPayload('01712345678', 'wrong password'), 'device_name' => 'x'])
        ->assertStatus(422)->assertJsonPath('code', 'auth.invalid_credentials');
});

it('authenticates API requests with the token and lists owned tokens without secrets', function () {
    $user = accountWith();
    $first = issueToken($this);
    issueToken($this, device: 'Tablet');

    $response = $this->withToken($first)->getJson('/api/v1/auth/tokens')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and(collect($response->json('data'))->firstWhere('is_current', true)['name'])->toBe('Rahim’s phone')
        ->and($response->getContent())->not->toContain(explode('|', $first)[1]);

    $this->withToken($first)->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.authentication.method', 'token');
});

it('revokes the current token', function () {
    accountWith();
    $token = issueToken($this);

    $this->withToken($token)->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('only revokes tokens the signed-in user owns', function () {
    accountWith();
    accountWith(IdentityType::Phone, '01812345678');
    $mine = issueToken($this);
    $theirs = issueToken($this, '01812345678');
    $theirId = (int) explode('|', $theirs)[0];

    $this->withToken($mine)->deleteJson("/api/v1/auth/tokens/{$theirId}")
        ->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    expect(PersonalAccessToken::query()->whereKey($theirId)->exists())->toBeTrue();

    $myId = (int) explode('|', $mine)[0];
    $this->withToken($mine)->deleteJson("/api/v1/auth/tokens/{$myId}")->assertNoContent();
});

it('refuses to revoke "the current token" for a browser session', function () {
    config(['sanctum.stateful' => ['localhost']]);
    accountWith();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload())->assertNoContent();

    $this->withHeaders(browserHeaders())->deleteJson('/api/v1/auth/tokens/current')
        ->assertForbidden()->assertJsonPath('code', 'auth.token_required');
});

it('keeps at most 10 tokens per user, dropping the least recently used', function () {
    $user = accountWith();

    // Spaced out so the per-IP burst limit (10 per minute) is not reached.
    foreach (range(1, 12) as $index) {
        issueToken($this, device: "Device {$index}");
        $this->travel(7)->seconds();
    }

    expect($user->tokens()->count())->toBe(10)
        ->and($user->tokens()->pluck('name')->all())->not->toContain('Device 1')->not->toContain('Device 2');
});

it('answers the per-IP token burst limit with 429 and the stable code', function () {
    accountWith();

    foreach (range(1, 10) as $index) {
        issueToken($this, device: "Device {$index}");
    }

    $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'One too many'])
        ->assertStatus(429)
        ->assertJsonPath('code', 'auth.too_many_attempts')
        ->assertHeader('Retry-After');
});

it('answers the per-IP session sign-in burst limit with 429 and the stable code', function () {
    config(['sanctum.stateful' => ['localhost']]);

    foreach (range(1, 20) as $index) {
        $this->withHeaders(browserHeaders())
            ->postJson('/api/v1/auth/session', signInPayload(sprintf('0171%07d', $index), 'wrong password'))
            ->assertStatus(422);
    }

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/auth/session', signInPayload('01719999999', 'wrong password'))
        ->assertStatus(429)
        ->assertJsonPath('code', 'auth.too_many_attempts')
        ->assertHeader('Retry-After');
});

it('stops accepting a token after it expires', function () {
    accountWith();
    $token = issueToken($this);

    $this->travel(91)->days();

    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('limits tokens to changing the password while a change is required', function () {
    UserFactory::new()->mustChangePassword()->withIdentity(IdentityType::Phone, '01712345678')->create();

    $response = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Phone'])->assertCreated();
    $token = $response->json('data.token');

    expect($response->json('data.abilities'))->toBe(TokenAbility::passwordChangeOnly())
        ->and($response->json('data.must_change_password'))->toBeTrue();

    $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertForbidden()->assertJsonPath('code', 'auth.password_change_required');
    $this->withToken($token)->patchJson('/api/v1/me/preferences', ['locale' => 'en'])->assertForbidden();
});

it('never stores the plain token or returns it again', function () {
    accountWith();
    $token = issueToken($this);

    $secret = explode('|', $token)[1];

    expect(PersonalAccessToken::query()->where('token', $secret)->exists())->toBeFalse()
        ->and(User::query()->first()->toJson())->not->toContain($secret);
});

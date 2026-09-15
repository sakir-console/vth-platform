<?php

require_once __DIR__.'/../../Helpers/IdentityAccess.php';

use App\Modules\IdentityAccess\Auth\LoginRateLimiter;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\LoginHistory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost']]);
});

it('signs in each account type with its identifier and password', function (IdentityType $type, string $stored, string $typed, ?string $mode) {
    $user = accountWith($type, $stored);

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/auth/session', signInPayload($typed, mode: $mode))
        ->assertNoContent();

    $this->assertAuthenticatedAs($user, 'web');

    $this->withHeaders(browserHeaders())
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.contexts', [])
        ->assertJsonPath('data.authentication.method', 'session');

    expect($user->fresh()->last_login_at)->not->toBeNull();
})->with([
    'guardian phone (Bangla digits)' => [IdentityType::Phone, '01712345678', '০১৭১২৩৪৫৬৭৮', 'phone'],
    'student username' => [IdentityType::Username, 'stest0001', 'STest0001', 'username'],
    'staff phone' => [IdentityType::Phone, '01812345678', '+880 1812-345678', 'phone_or_email'],
    'staff email' => [IdentityType::Email, 'staff@example.com', 'Staff@Example.com', 'phone_or_email'],
    'no format hint' => [IdentityType::Email, 'rahim@example.com', 'rahim@example.com', null],
]);

it('regenerates the session on sign-in', function () {
    accountWith();
    $this->withHeaders(browserHeaders())->get('/sanctum/csrf-cookie');
    $before = session()->getId();

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload())->assertNoContent();

    expect(session()->getId())->not->toBe($before);
});

it('answers wrong passwords, unknown identifiers, inactive accounts and missing passwords identically', function () {
    accountWith(IdentityType::Phone, '01712345678');
    accountWith(IdentityType::Phone, '01812345678', ['status' => AccountStatus::Inactive]);
    UserFactory::new()->withoutPassword()->withIdentity(IdentityType::Phone, '01912345678')->create();

    $responses = collect([
        signInPayload('01712345678', 'not the password'),
        signInPayload('01312345678'),
        signInPayload('01812345678'),
        signInPayload('01912345678'),
    ])->map(fn (array $payload) => $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', $payload));

    $responses->each(fn ($response) => $response->assertStatus(422)->assertJsonPath('code', 'auth.invalid_credentials'));

    // Byte-identical bodies with nothing beyond the message and code: no hint which case occurred.
    expect($responses->map->getContent()->unique())->toHaveCount(1)
        ->and(array_keys($responses->first()->json()))->toBe(['message', 'code']);

    $this->assertGuest('web');
});

it('explains pending and suspended accounts only after the password is verified', function (AccountStatus $status, string $code) {
    accountWith(state: ['status' => $status]);

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01712345678', 'wrong password'))
        ->assertStatus(422)->assertJsonPath('code', 'auth.invalid_credentials');

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload())
        ->assertForbidden()->assertJsonPath('code', $code);

    $this->assertGuest('web');
})->with([
    [AccountStatus::Pending, 'auth.account_pending'],
    [AccountStatus::Suspended, 'auth.account_suspended'],
]);

it('refuses an expired temporary password but allows one that has not expired', function () {
    UserFactory::new()->mustChangePassword(now()->subMinute())->withIdentity(IdentityType::Phone, '01712345678')->create();
    UserFactory::new()->mustChangePassword(now()->addDay())->withIdentity(IdentityType::Phone, '01812345678')->create();

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01712345678'))
        ->assertForbidden()->assertJsonPath('code', 'auth.temporary_password_expired');

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01812345678'))
        ->assertNoContent();
});

it('reports a malformed identifier as a validation error', function () {
    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/auth/session', signInPayload('42', mode: 'username'))
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors('identifier');
});

it('limits repeated failures per identifier, including for unknown identifiers, without storing them', function (string $identifier) {
    if ($identifier === '01712345678') {
        accountWith();
    }

    foreach (range(1, LoginRateLimiter::IDENTIFIER_IP_ATTEMPTS) as $attempt) {
        $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload($identifier, 'wrong password'))
            ->assertStatus(422);
    }

    $blocked = $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload($identifier));

    $blocked->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts')->assertHeader('Retry-After');
    expect($blocked->json('retry_after'))->toBeInt()->toBeGreaterThan(0);
    $this->assertGuest('web');

    if ($identifier !== '01712345678') {
        expect(LoginHistory::query()->count())->toBe(0);
    }
})->with(['existing account' => '01712345678', 'unknown identifier' => '01312345678']);

it('refuses session sign-in from clients that are not the first-party browser app', function () {
    accountWith();

    $this->postJson('/api/v1/auth/session', signInPayload())
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.session_required');
});

it('signs out and ends the session', function () {
    accountWith();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload())->assertNoContent();

    $this->withHeaders(browserHeaders())->deleteJson('/api/v1/auth/session')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->assertGuest('web');
    $this->withHeaders(browserHeaders())->getJson('/api/v1/me')->assertUnauthorized();
});

it('never logs the password', function () {
    $logged = [];
    Log::listen(function ($message) use (&$logged) {
        $logged[] = json_encode([$message->message, $message->context]);
    });
    accountWith();

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01712345678', 'secret wrong phrase'));
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload());

    expect(implode("\n", $logged))->not->toContain('secret wrong phrase')->not->toContain(UserFactory::PASSWORD);
});

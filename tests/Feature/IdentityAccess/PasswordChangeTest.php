<?php

require_once __DIR__.'/../../Helpers/IdentityAccess.php';

use App\Modules\IdentityAccess\Actions\ChangePassword;
use App\Modules\IdentityAccess\Enums\IdentityType;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function changePayload(string $new = 'a brand new pass phrase', ?string $current = null, ?string $confirmation = null): array
{
    return [
        'current_password' => $current ?? UserFactory::PASSWORD,
        'password' => $new,
        'password_confirmation' => $confirmation ?? $new,
    ];
}

it('changes the password, clears the forced-change state and revokes every other session and token', function () {
    config(['sanctum.stateful' => ['localhost']]);
    $user = UserFactory::new()->mustChangePassword(now()->addDay())->withIdentity(IdentityType::Phone, '01712345678')->create();
    $user->createToken('Old phone');
    $user->createToken('Tablet');
    DB::table('sessions')->insert(['id' => 'other-browser', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    config(['session.driver' => 'database']);

    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload())->assertNoContent();

    $this->withHeaders(browserHeaders())->putJson('/api/v1/me/password', changePayload())
        ->assertOk()
        ->assertJsonPath('data.account.must_change_password', false)
        ->assertJsonPath('data.account.temporary_password_expires_at', null);

    $user->refresh();

    expect(Hash::check('a brand new pass phrase', $user->password))->toBeTrue()
        ->and($user->password_changed_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'other-browser')->exists())->toBeFalse();

    $this->withHeaders(browserHeaders())->getJson('/api/v1/me')->assertOk();
});

it('keeps the token that made the change and revokes the others', function () {
    $user = accountWith();
    $user->createToken('Old phone');
    $token = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'This phone'])->json('data.token');

    $this->withToken($token)->putJson('/api/v1/me/password', changePayload())->assertOk();

    expect($user->tokens()->pluck('name')->all())->toBe(['This phone']);
});

it('rejects a wrong current password and limits repeated attempts', function () {
    accountWith();
    $token = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Phone'])->json('data.token');

    foreach (range(1, ChangePassword::ATTEMPTS) as $attempt) {
        $this->withToken($token)->putJson('/api/v1/me/password', changePayload(current: 'not my password'))
            ->assertStatus(422)->assertJsonPath('code', 'auth.current_password_incorrect');
    }

    $this->withToken($token)->putJson('/api/v1/me/password', changePayload())
        ->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
});

it('applies the password policy with Bengali digits in Bangla messages', function () {
    accountWith();
    $token = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Phone'])->json('data.token');

    $short = $this->withToken($token)->putJson('/api/v1/me/password', changePayload('short'), ['Accept-Language' => 'bn'])
        ->assertStatus(422)->assertJsonValidationErrors('password');

    expect(implode(' ', $short->json('errors.password')))->toContain('৮');

    $this->withToken($token)->putJson('/api/v1/me/password', changePayload(UserFactory::PASSWORD))
        ->assertStatus(422)->assertJsonValidationErrors('password');

    $this->withToken($token)->putJson('/api/v1/me/password', changePayload('01712345678'))
        ->assertStatus(422)->assertJsonValidationErrors('password');

    $this->withToken($token)->putJson('/api/v1/me/password', changePayload('a brand new pass phrase', confirmation: 'another phrase'))
        ->assertStatus(422)->assertJsonValidationErrors('password');
});

it('requires authentication', function () {
    $this->putJson('/api/v1/me/password', changePayload())->assertUnauthorized();
});

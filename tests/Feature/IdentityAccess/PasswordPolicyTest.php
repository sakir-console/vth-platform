<?php

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\IdentityAccess\Rules\PasswordPolicy;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;

function passwordErrors(string $password, ?User $user = null, ?string $confirmation = null): array
{
    return Validator::make(
        ['password' => $password, 'password_confirmation' => $confirmation ?? $password],
        ['password' => PasswordPolicy::rules($user)],
    )->errors()->get('password');
}

function userWithIdentities(array $identities): User
{
    $user = new User;
    $user->setRelation('identities', collect(array_map(
        fn (array $identity) => (new UserIdentity)->forceFill(['type' => $identity[0], 'identifier' => $identity[1], 'is_primary' => true]),
        $identities,
    )));

    return $user;
}

beforeEach(fn () => App::setLocale('en'));

it('accepts passphrases without composition rules', function (string $password) {
    expect(passwordErrors($password))->toBe([]);
})->with(['sunny river morning', 'আমার বাড়ি ঢাকায়', 'tiger lemon 42']);

it('requires at least eight characters', function () {
    expect(passwordErrors('short12'))->not->toBe([]);
});

it('rejects passwords longer than bcrypt can use', function () {
    // 25 Bangla characters are 75 bytes.
    expect(implode(' ', passwordErrors(str_repeat('আ', 25))))->toContain('72 bytes');
});

it('rejects common and trivial passwords', function (string $password) {
    expect(passwordErrors($password))->not->toBe([]);
})->with(['password123', 'Bangladesh', '11111111', '12345678', 'abcdefgh']);

it('rejects a password that repeats the account identifiers', function (string $password) {
    $user = userWithIdentities([
        [IdentityType::Phone, '+8801712345678'],
        [IdentityType::Email, 'rahim.khan@example.com'],
        [IdentityType::Username, 'stest0001'],
    ]);

    expect(passwordErrors($password, $user))->not->toBe([]);
})->with(['01712345678', '8801712345678', 'rahim.khan', 'stest0001']);

it('requires matching confirmation', function () {
    expect(passwordErrors('sunny river morning', confirmation: 'sunny river evening'))->not->toBe([]);
});

it('shows Bengali digits in Bangla messages', function () {
    App::setLocale('bn');

    $messages = implode(' ', passwordErrors('ছোট'));

    expect($messages)->toContain('৮')->not->toMatch('/\d/');
});

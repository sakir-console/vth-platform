<?php

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginMode;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;

/** @return array<string, mixed> */
function identifierVectors(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/identifier-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
}

dataset('valid phones', fn () => identifierVectors()['phone']['valid']);
dataset('invalid phones', fn () => array_map(fn (string $input) => [$input], identifierVectors()['phone']['invalid']));
dataset('valid emails', fn () => identifierVectors()['email']['valid']);
dataset('invalid emails', fn () => array_map(fn (string $input) => [$input], identifierVectors()['email']['invalid']));
dataset('valid usernames', fn () => identifierVectors()['username']['valid']);
dataset('invalid usernames', fn () => array_map(fn (string $input) => [$input], identifierVectors()['username']['invalid']));
dataset('masking', fn () => identifierVectors()['masking']);

it('normalises Bangladeshi mobile numbers to E.164', function (string $input, string $canonical) {
    expect((new IdentifierNormalizer)->phone($input))
        ->toEqual(new NormalizedIdentifier(IdentityType::Phone, $canonical));
})->with('valid phones');

it('rejects malformed mobile numbers', function (string $input) {
    (new IdentifierNormalizer)->phone($input);
})->with('invalid phones')->throws(InvalidIdentifier::class);

it('normalises email addresses for deterministic lookup', function (string $input, string $canonical) {
    expect((new IdentifierNormalizer)->email($input)->value)->toBe($canonical);
})->with('valid emails');

it('rejects malformed email addresses', function (string $input) {
    (new IdentifierNormalizer)->email($input);
})->with('invalid emails')->throws(InvalidIdentifier::class);

it('normalises usernames to lowercase ASCII', function (string $input, string $canonical) {
    expect((new IdentifierNormalizer)->username($input)->value)->toBe($canonical);
})->with('valid usernames');

it('rejects unsafe, reserved or ambiguous usernames', function (string $input) {
    (new IdentifierNormalizer)->username($input);
})->with('invalid usernames')->throws(InvalidIdentifier::class);

it('uses the login mode only to choose the parser', function () {
    $normalizer = new IdentifierNormalizer;

    expect($normalizer->parse('01712345678', LoginMode::Phone)->type)->toBe(IdentityType::Phone)
        ->and($normalizer->parse('stest0001', LoginMode::Username)->type)->toBe(IdentityType::Username)
        ->and($normalizer->parse('staff@test.vth.invalid', LoginMode::PhoneOrEmail)->type)->toBe(IdentityType::Email)
        ->and($normalizer->parse('01712345678', LoginMode::PhoneOrEmail)->type)->toBe(IdentityType::Phone)
        ->and($normalizer->parse('stest0001', null)->type)->toBe(IdentityType::Username)
        ->and($normalizer->parse('০১৭১২৩৪৫৬৭৮', null)->type)->toBe(IdentityType::Phone);
});

it('never parses a numeric student roll number as a username', function () {
    (new IdentifierNormalizer)->parse('42', LoginMode::Username);
})->throws(InvalidIdentifier::class);

it('reports which type failed without revealing anything else', function () {
    try {
        (new IdentifierNormalizer)->parse('not valid!', null);
    } catch (InvalidIdentifier $invalid) {
        expect($invalid->type)->toBeNull();

        return;
    }

    test()->fail('Expected InvalidIdentifier.');
});

it('masks phone numbers and email addresses but not usernames', function (string $type, string $value, string $masked) {
    $identifier = new NormalizedIdentifier(IdentityType::from($type), $value);

    expect($identifier->masked())->toBe($masked)
        ->and($identifier->isMasked())->toBe($type !== 'username');
})->with('masking');

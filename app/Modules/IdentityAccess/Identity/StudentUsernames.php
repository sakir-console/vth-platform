<?php

namespace App\Modules\IdentityAccess\Identity;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Server-generated student sign-in usernames: "s" followed by seven
 * characters from an alphabet without look-alikes (no i, l, o, 0, 1), so a
 * child or guardian can copy it by hand. They contain a letter and are never
 * derived from names or roll numbers (D-041). Uniqueness is enforced by the
 * user_identities unique key; a collision retries with a new candidate a
 * bounded number of times.
 */
class StudentUsernames
{
    public const ATTEMPTS = 5;

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Creates the primary username identity of a new student account inside
     * the caller's transaction and returns the username.
     */
    public function assign(User $student): string
    {
        $normalizer = new IdentifierNormalizer;

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $username = $normalizer->username($this->candidate())->value;

            try {
                $student->identities()->create([
                    'type' => IdentityType::Username,
                    'identifier' => $username,
                    'is_primary' => true,
                    'verified_at' => null,
                ]);

                return $username;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RefusedRequest(ApiErrorCode::Conflict, 409);
    }

    protected function candidate(): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $username = 's';

        for ($i = 0; $i < 7; $i++) {
            $username .= self::ALPHABET[random_int(0, $last)];
        }

        return $username;
    }
}

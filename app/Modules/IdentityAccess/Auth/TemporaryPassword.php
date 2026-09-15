<?php

namespace App\Modules\IdentityAccess\Auth;

/**
 * Server-generated temporary passwords for accounts created by an
 * administrator. The alphabet leaves out characters that are easy to confuse
 * when a password is read out or copied by hand (0/O, 1/l/I). Sixteen
 * characters give about 92 bits of entropy. Only the hash is stored; the
 * plain value is returned once to the administrator and never logged.
 */
final class TemporaryPassword
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    public const LENGTH = 16;

    public static function generate(): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $password = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $password .= self::ALPHABET[random_int(0, $last)];
        }

        return $password;
    }
}

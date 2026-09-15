<?php

namespace App\Modules\IdentityAccess\Identity;

use App\Modules\IdentityAccess\Enums\IdentityType;

/**
 * A sign-in identifier in its canonical stored form.
 */
final readonly class NormalizedIdentifier
{
    public function __construct(
        public IdentityType $type,
        public string $value,
    ) {}

    /**
     * Display form for API responses. Phone numbers and email addresses are
     * masked; usernames are shown in full because students need their login ID.
     */
    public function masked(): string
    {
        return match ($this->type) {
            IdentityType::Phone => self::maskPhone($this->value),
            IdentityType::Email => self::maskEmail($this->value),
            IdentityType::Username => $this->value,
        };
    }

    public function isMasked(): bool
    {
        return $this->type !== IdentityType::Username;
    }

    private static function maskPhone(string $e164): string
    {
        $national = substr($e164, 4);

        return '+880 '.substr($national, 0, 2).'•• •••• '.substr($national, -2);
    }

    private static function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);
        $dot = strrpos($domain, '.');
        $suffix = $dot === false ? '' : substr($domain, $dot);

        return substr($local, 0, strlen($local) > 2 ? 2 : 1).'•••@'.substr($domain, 0, 1).'•••'.$suffix;
    }
}

<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Authentication lifecycle of a user account. Approval flows that move an
 * account between statuses arrive in Phase 1D.
 */
enum AccountStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Inactive = 'inactive';

    public function canAuthenticate(): bool
    {
        return $this === self::Active;
    }

    /**
     * Failure reported after the password was verified. Inactive accounts are
     * reported like unknown identifiers so closed accounts stay hidden.
     */
    public function failureReason(): ?LoginFailureReason
    {
        return match ($this) {
            self::Active => null,
            self::Pending => LoginFailureReason::AccountPending,
            self::Suspended => LoginFailureReason::AccountSuspended,
            self::Inactive => LoginFailureReason::InvalidCredentials,
        };
    }
}

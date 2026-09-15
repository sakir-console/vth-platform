<?php

namespace App\Modules\Institute\Enums;

/**
 * Status of a guardian–student link. Only "verified" grants a guardian access
 * to the child, and only while the link's institute, the student's
 * membership and both accounts are active. Final statuses are kept as history.
 * The generated columns of guardian_student_links use the same lists.
 */
enum GuardianLinkStatus: string
{
    case PendingVerification = 'pending_verification';
    case PendingGuardianAcceptance = 'pending_guardian_acceptance';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Revoked = 'revoked';

    /**
     * @return list<self>
     */
    public static function live(): array
    {
        return [self::PendingVerification, self::PendingGuardianAcceptance, self::Verified];
    }

    public function isPending(): bool
    {
        return $this === self::PendingVerification || $this === self::PendingGuardianAcceptance;
    }
}

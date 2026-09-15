<?php

namespace App\Modules\Institute\Enums;

/**
 * Lifecycle of a guardian's application to enrol a child. Independent of the
 * guardian's account status, any membership and any guardian link.
 */
enum StudentApplicationStatus: string
{
    case PendingInstituteApproval = 'pending_institute_approval';
    case MoreInformationRequired = 'more_information_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::PendingInstituteApproval, self::MoreInformationRequired];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}

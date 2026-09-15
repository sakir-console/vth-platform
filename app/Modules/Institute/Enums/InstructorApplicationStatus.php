<?php

namespace App\Modules\Institute\Enums;

/**
 * Lifecycle of an instructor application. Independent of the account
 * status, the membership status and identity verification: rejection or
 * withdrawal never changes the account or any membership.
 */
enum InstructorApplicationStatus: string
{
    case PendingInstituteApproval = 'pending_institute_approval';
    case MoreInformationRequired = 'more_information_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /**
     * Open statuses. The generated column instructor_applications.open_institute_id
     * uses the same list.
     *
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

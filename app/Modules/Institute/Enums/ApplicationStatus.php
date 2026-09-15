<?php

namespace App\Modules\Institute\Enums;

/**
 * Lifecycle of an institute application.
 *
 * "pending_verification" is not stored: in V1 it is only the synchronous
 * format and completeness check performed at submission (required fields,
 * contact and EIIN format, documents). It does not verify contact ownership
 * or official institute records.
 */
enum ApplicationStatus: string
{
    case Draft = 'draft';
    case PendingGlobalApproval = 'pending_global_approval';
    case MoreInformationRequired = 'more_information_required';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /**
     * Statuses counted by the per-applicant open-application limit.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Draft, self::PendingGlobalApproval, self::MoreInformationRequired];
    }

    /**
     * Submitted and awaiting a decision. The generated column
     * institute_applications.open_eiin uses the same list.
     *
     * @return list<self>
     */
    public static function underReview(): array
    {
        return [self::PendingGlobalApproval, self::MoreInformationRequired];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** Fields and documents can be changed and the application (re)submitted. */
    public function isEditableByApplicant(): bool
    {
        return $this === self::Draft || $this === self::MoreInformationRequired;
    }
}

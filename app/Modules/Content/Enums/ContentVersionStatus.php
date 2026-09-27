<?php

namespace App\Modules\Content\Enums;

/**
 * The lifecycle of a lesson version: draft → in_review → published →
 * superseded or withdrawn; drafts and versions in review may be discarded.
 */
enum ContentVersionStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Published = 'published';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';
    case Discarded = 'discarded';

    /** Draft or in review: at most one per content. */
    public function isOpen(): bool
    {
        return $this === self::Draft || $this === self::InReview;
    }
}

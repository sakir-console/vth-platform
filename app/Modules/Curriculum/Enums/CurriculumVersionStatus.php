<?php

namespace App\Modules\Curriculum\Enums;

/**
 * The lifecycle of a curriculum version: draft → in_review → published →
 * superseded; drafts and versions in review may be discarded. published,
 * superseded and discarded are final.
 */
enum CurriculumVersionStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Published = 'published';
    case Superseded = 'superseded';
    case Discarded = 'discarded';

    /** Draft or in review: at most one per curriculum. */
    public function isOpen(): bool
    {
        return $this === self::Draft || $this === self::InReview;
    }
}

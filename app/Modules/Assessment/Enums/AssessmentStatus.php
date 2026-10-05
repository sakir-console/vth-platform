<?php

namespace App\Modules\Assessment\Enums;

/**
 * The stored lifecycle of an assessment (§6.1): draft → published → closed,
 * or cancelled.
 */
enum AssessmentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

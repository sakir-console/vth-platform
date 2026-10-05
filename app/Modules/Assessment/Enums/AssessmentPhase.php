<?php

namespace App\Modules\Assessment\Enums;

/**
 * The phase of an assessment, derived on read from its status, its window
 * and today (Asia/Dhaka, D-225); never stored and never closed by a scheduler.
 */
enum AssessmentPhase: string
{
    case Draft = 'draft';
    case Upcoming = 'upcoming';
    case Open = 'open';
    case Ended = 'ended';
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

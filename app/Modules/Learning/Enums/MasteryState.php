<?php

namespace App\Modules\Learning\Enums;

/**
 * The mastery state of a concept for one student (D-162). `not_started` is
 * never stored: it is the state of a concept without a mastery row.
 */
enum MasteryState: string
{
    case NotStarted = 'not_started';
    case Learning = 'learning';
    case Provisional = 'provisional';
    case Mastered = 'mastered';
    case Struggling = 'struggling';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

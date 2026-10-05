<?php

namespace App\Modules\Assessment\Enums;

/**
 * The status of a child's in-app attempt (A3): open until handed in.
 */
enum AttemptStatus: string
{
    case Open = 'open';
    case Submitted = 'submitted';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

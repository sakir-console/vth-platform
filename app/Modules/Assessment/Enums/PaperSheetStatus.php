<?php

namespace App\Modules\Assessment\Enums;

/**
 * The status of a stored paper sheet (A5). A child without a sheet row is
 * reported as not_entered.
 */
enum PaperSheetStatus: string
{
    case Entered = 'entered';
    case Absent = 'absent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

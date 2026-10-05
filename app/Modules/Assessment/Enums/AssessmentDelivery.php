<?php

namespace App\Modules\Assessment\Enums;

/**
 * How a class check is taken (D-207): children answer on a device (in_app),
 * or on a printed question paper whose answers the teacher enters (paper).
 */
enum AssessmentDelivery: string
{
    case InApp = 'in_app';
    case Paper = 'paper';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

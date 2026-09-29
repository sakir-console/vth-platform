<?php

namespace App\Modules\Learning\Enums;

/**
 * The status of a learning run. `completed` and `expired` are ended.
 */
enum RunStatus: string
{
    case Explaining = 'explaining';
    case Checking = 'checking';
    case Completed = 'completed';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

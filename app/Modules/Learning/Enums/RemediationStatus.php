<?php

namespace App\Modules\Learning\Enums;

/**
 * The status of a foundation walk. Only `active` is open.
 */
enum RemediationStatus: string
{
    case Active = 'active';
    case Resolved = 'resolved';
    case Abandoned = 'abandoned';
    case Superseded = 'superseded';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

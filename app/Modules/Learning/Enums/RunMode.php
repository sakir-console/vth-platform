<?php

namespace App\Modules\Learning\Enums;

/**
 * How a run presents its content: with explanation (full) or questions only
 * (check_only, for probes and reviews without a refresher).
 */
enum RunMode: string
{
    case Full = 'full';
    case CheckOnly = 'check_only';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

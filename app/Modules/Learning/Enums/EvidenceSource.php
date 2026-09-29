<?php

namespace App\Modules\Learning\Enums;

/**
 * The source of a mastery evidence row. Phase 4 has one; Phase 5 adds
 * sources by widening the CHECK (§3.6).
 */
enum EvidenceSource: string
{
    case CheckRound = 'check_round';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

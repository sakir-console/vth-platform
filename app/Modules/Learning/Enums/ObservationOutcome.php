<?php

namespace App\Modules\Learning\Enums;

/**
 * The outcome of a misconception observation (D-204): `hit` for the linked
 * wrong answer a child gave, `clean` for a right answer to a question that
 * carries a link to the misconception.
 */
enum ObservationOutcome: string
{
    case Hit = 'hit';
    case Clean = 'clean';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

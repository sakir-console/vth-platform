<?php

namespace App\Modules\Learning\Enums;

/**
 * The outcome of a completed run: its last round passed, not yet, or a
 * question-less lesson read (D-161).
 */
enum RunOutcome: string
{
    case Passed = 'passed';
    case NotYet = 'not_yet';
    case Read = 'read';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

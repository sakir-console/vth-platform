<?php

namespace App\Modules\Assessment\Enums;

/**
 * Which printable copy of a paper check is asked for (T16): the question
 * paper, or the separate answer key. Neither carries child data.
 */
enum PrintCopy: string
{
    case Questions = 'questions';
    case Key = 'key';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

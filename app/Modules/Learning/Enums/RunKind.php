<?php

namespace App\Modules\Learning\Enums;

/**
 * The kind of a learning run (D-159): one pass through a lesson, a next-day
 * refresher (review), a foundation probe, or a targeted practice of one
 * recurring misconception (Phase 5, D-206).
 */
enum RunKind: string
{
    case Lesson = 'lesson';
    case Review = 'review';
    case Probe = 'probe';
    case Practice = 'practice';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

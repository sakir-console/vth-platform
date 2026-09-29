<?php

namespace App\Modules\Learning\Enums;

/**
 * The fixed badge catalogue (D-194), in catalogue order. `topic_mastered`
 * is awarded once per topic lineage; every other badge once.
 */
enum BadgeKey: string
{
    case FirstLesson = 'first_lesson';
    case Lessons5 = 'lessons_5';
    case Lessons20 = 'lessons_20';
    case FirstMastered = 'first_mastered';
    case Mastered10 = 'mastered_10';
    case TopicMastered = 'topic_mastered';
    case FoundationFixed = 'foundation_fixed';
    case Refreshers5 = 'refreshers_5';
    case Streak3 = 'streak_3';
    case Streak7 = 'streak_7';
    case Streak30 = 'streak_30';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

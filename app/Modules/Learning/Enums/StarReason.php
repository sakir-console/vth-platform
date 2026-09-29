<?php

namespace App\Modules\Learning\Enums;

/**
 * Why stars were awarded (D-193), in the order RewardRules writes them.
 */
enum StarReason: string
{
    case CorrectAnswer = 'correct_answer';
    case LessonFinished = 'lesson_finished';
    case ReviewPassed = 'review_passed';
    case ConceptMastered = 'concept_mastered';
    case FoundationFixed = 'foundation_fixed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

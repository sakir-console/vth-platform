<?php

namespace App\Modules\Assessment\Enums;

/**
 * Why an assessment cannot be published yet (422 assessment.incomplete +
 * problems, and the builder's problem list).
 */
enum AssessmentProblemCode: string
{
    case ItemsTooFew = 'items_too_few';
    case QuestionOutdated = 'question_outdated';
    case QuestionUnavailable = 'question_unavailable';
    case WindowMissing = 'window_missing';
    case OpensInPast = 'opens_in_past';
    case CurriculumChanged = 'curriculum_changed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

<?php

namespace App\Modules\Learning\Enums;

/**
 * How a foundation walk ended (§3.4 L2).
 */
enum RemediationResolution: string
{
    case FoundationFixed = 'foundation_fixed';
    case NoGapFound = 'no_gap_found';
    case RootStillHard = 'root_still_hard';
    case Left = 'left';
    case CurriculumChanged = 'curriculum_changed';
    case EnrollmentChanged = 'enrollment_changed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

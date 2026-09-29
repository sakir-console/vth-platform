<?php

namespace App\Modules\Learning\Enums;

/**
 * One append-only step of a foundation walk (§6.8). The probe, learn and
 * root pass/fail outcomes carry the run that decided them.
 */
enum RemediationStepOutcome: string
{
    case SkippedMastered = 'skipped_mastered';
    case SkippedNoMaterial = 'skipped_no_material';
    case SkippedDepth = 'skipped_depth';
    case SkippedLimit = 'skipped_limit';
    case ProbePassed = 'probe_passed';
    case ProbeFailed = 'probe_failed';
    case LearnPassed = 'learn_passed';
    case LearnFailed = 'learn_failed';
    case MovedOn = 'moved_on';
    case RootPassed = 'root_passed';
    case RootFailed = 'root_failed';
    case RootSkipped = 'root_skipped';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

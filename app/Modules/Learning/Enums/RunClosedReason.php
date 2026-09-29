<?php

namespace App\Modules\Learning\Enums;

/**
 * Why a run was expired, the first matching reason of RunUsability (§6.1).
 */
enum RunClosedReason: string
{
    case Idle = 'idle';
    case ContentWithdrawn = 'content_withdrawn';
    case ContentUnplaced = 'content_unplaced';
    case EnrollmentChanged = 'enrollment_changed';
    case ClassSubjectUnavailable = 'class_subject_unavailable';
    case RemediationEnded = 'remediation_ended';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

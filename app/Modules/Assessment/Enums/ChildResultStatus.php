<?php

namespace App\Modules\Assessment\Enums;

/**
 * A roster child's status in one assessment, derived on read: in-app
 * checks use not_started, in_progress, submitted and ended_unsubmitted;
 * paper checks not_entered, entered and absent.
 */
enum ChildResultStatus: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case EndedUnsubmitted = 'ended_unsubmitted';
    case NotEntered = 'not_entered';
    case Entered = 'entered';
    case Absent = 'absent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

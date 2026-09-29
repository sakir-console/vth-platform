<?php

namespace App\Modules\Learning\Enums;

/**
 * What recorded a confusion: the child's "I didn't understand" (learner)
 * or the automatic re-explanation after a failed round (check_round).
 */
enum ConfusionTrigger: string
{
    case Learner = 'learner';
    case CheckRound = 'check_round';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

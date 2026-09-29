<?php

namespace App\Modules\Learning\Enums;

/**
 * The action of a walk's pointer (§6.8).
 */
enum RemediationAction: string
{
    case Probe = 'probe';
    case Learn = 'learn';
    case RelearnRoot = 'relearn_root';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}

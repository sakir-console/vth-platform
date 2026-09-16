<?php

namespace App\Modules\Academic\Enums;

/**
 * planned (draft session) and active are live; ended and cancelled are
 * immutable. Only active assignments in an active session grant roster access.
 */
enum InstructorAssignmentStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';

    public function isLive(): bool
    {
        return $this === self::Planned || $this === self::Active;
    }

    /**
     * @return list<string>
     */
    public static function liveValues(): array
    {
        return [self::Planned->value, self::Active->value];
    }
}

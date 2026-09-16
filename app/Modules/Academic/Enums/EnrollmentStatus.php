<?php

namespace App\Modules\Academic\Enums;

/**
 * planned (draft session) and active are live; every other status is an
 * ending and immutable. Only active occupies the student's single current
 * enrollment across VTH.
 */
enum EnrollmentStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Moved = 'moved';
    case Withdrawn = 'withdrawn';
    case TransferredOut = 'transferred_out';
    case Completed = 'completed';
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

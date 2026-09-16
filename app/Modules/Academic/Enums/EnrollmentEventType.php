<?php

namespace App\Modules\Academic\Enums;

enum EnrollmentEventType: string
{
    case Created = 'created';
    case RollChanged = 'roll_changed';
    case Activated = 'activated';
    case Moved = 'moved';
    case Ended = 'ended';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
}

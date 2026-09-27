<?php

namespace App\Modules\Content\Enums;

/**
 * The tone of a callout block.
 */
enum CalloutTone: string
{
    case Tip = 'tip';
    case Remember = 'remember';
    case RealLife = 'real_life';
    case Careful = 'careful';
}

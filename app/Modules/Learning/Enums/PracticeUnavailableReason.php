<?php

namespace App\Modules\Learning\Enums;

/**
 * Why a practice offer is not available right now (D-206), the `reason` of
 * 409 learning_practice.not_offered and of an unavailable offer.
 */
enum PracticeUnavailableReason: string
{
    case NotRecurring = 'not_recurring';
    case PractisedToday = 'practised_today';
    case DailyLimit = 'daily_limit';
}

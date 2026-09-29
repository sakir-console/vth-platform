<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Learning\Enums\BadgeKey;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\RewardQueries;
use App\Modules\Learning\Support\StreakCalendar;

/**
 * LearnerRewards (L16, spec §9.1, D-193…D-196): the child's own stars
 * (total across institutes, this week's, the most recent), their streak
 * (current, best, today, the last seven days with rest days), the badges
 * earned (newest first) and the badges still to earn in catalogue order
 * (without topic badges). Only the signed-in child's own rows are read;
 * nothing compares children.
 */
final class LearnerRewardsPresenter
{
    public function __construct(
        private readonly RewardQueries $rewards,
        private readonly BadgePresenter $badges,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forStudent(string $studentId, string $locale): array
    {
        $today = LearnerClock::today();
        $rest = array_map('intval', (array) config('vth.learning.streak_rest_weekdays'));
        $dates = $this->rewards->studyDates($studentId);
        $days = StreakCalendar::week($dates, $today, $rest);
        $earned = $this->rewards->badges($studentId);
        $keys = $earned->pluck('badge_key')->map(fn (mixed $key): string => (string) $key)->all();

        return [
            'today' => $today,
            'stars' => [
                'total' => $this->rewards->total($studentId),
                'this_week' => $this->rewards->week($studentId, null, $days[0]['date'], $today),
                'recent' => $this->rewards->recent($studentId, (int) config('vth.learning.rewards_recent_shown')),
            ],
            'streak' => [
                'current' => StreakCalendar::current($dates, $today, $rest),
                'best' => StreakCalendar::best($dates, $rest),
                'studied_today' => in_array($today, $dates, true),
                'days' => $days,
            ],
            'badges' => $earned->map(fn (object $badge): array => $this->badges->view($badge, $locale))->values()->all(),
            'next_badges' => array_values(array_filter(
                BadgeKey::values(),
                fn (string $key): bool => $key !== BadgeKey::TopicMastered->value && ! in_array($key, $keys, true),
            )),
        ];
    }
}

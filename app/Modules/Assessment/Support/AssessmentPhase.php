<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Enums\AssessmentPhase as Phase;

/**
 * The phase and the allowed actions of an assessment (spec §5.6, D-225),
 * pure: computed from the stored status, the inclusive window dates and
 * today (Asia/Dhaka `Y-m-d` strings), never stored and never closed by a
 * scheduler. `draft`, `cancelled` and `closed` are their status; a
 * `published` assessment is `upcoming` before `opens_on`, `open` until
 * `closes_on` (inclusive) and `ended` after it.
 */
final class AssessmentPhase
{
    public static function of(string $status, ?string $opensOn, ?string $closesOn, string $today): Phase
    {
        return match ($status) {
            'draft' => Phase::Draft,
            'cancelled' => Phase::Cancelled,
            'closed' => Phase::Closed,
            default => match (true) {
                $opensOn === null || $closesOn === null => Phase::Upcoming,
                strcmp($today, $opensOn) < 0 => Phase::Upcoming,
                strcmp($today, $closesOn) <= 0 => Phase::Open,
                default => Phase::Ended,
            },
        };
    }

    /**
     * The phase a student sees: a closed assessment shows as ended.
     */
    public static function forStudent(string $status, ?string $opensOn, ?string $closesOn, string $today): Phase
    {
        $phase = self::of($status, $opensOn, $closesOn, $today);

        return $phase === Phase::Closed ? Phase::Ended : $phase;
    }

    /**
     * Whether a published assessment has reached its first day.
     */
    public static function hasOpened(?string $opensOn, string $today): bool
    {
        return $opensOn !== null && strcmp($today, $opensOn) >= 0;
    }

    /**
     * The teacher's allowed actions (hints for the UI, re-checked by every
     * writer): save and publish a draft; close a published assessment from
     * `opens_on`; cancel a draft, or a published one without responses;
     * enter marks on a published paper assessment from `opens_on`; results
     * of a published or closed one; print anything not cancelled.
     *
     * @return array{save: bool, publish: bool, close: bool, cancel: bool, enter_marks: bool, results: bool, print: bool}
     */
    public static function allowedActions(string $status, string $delivery, ?string $opensOn, string $today, bool $hasResponses): array
    {
        $draft = $status === 'draft';
        $published = $status === 'published';
        $opened = $published && self::hasOpened($opensOn, $today);

        return [
            'save' => $draft,
            'publish' => $draft,
            'close' => $opened,
            'cancel' => $draft || ($published && ! $hasResponses),
            'enter_marks' => $opened && $delivery === 'paper',
            'results' => $published || $status === 'closed',
            'print' => $status !== 'cancelled',
        ];
    }
}

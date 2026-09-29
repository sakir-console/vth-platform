<?php

namespace App\Modules\Learning\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Mastery per student and concept (D-162, spec §6.6), pure. One evidence
 * round is applied at a time:
 *
 * - a pass makes the concept provisional, and a provisional concept
 *   mastered only on a later Asia/Dhaka date than the one it became
 *   provisional;
 * - a fail makes it struggling after $struggleAfter consecutive failed
 *   rounds, a mastered concept provisional ("confirm it again tomorrow"),
 *   and anything else learning.
 *
 * The projection is a fold of the evidence rows, so the stored row can
 * always be rebuilt (replay test). Dates are Y-m-d strings.
 */
final class MasteryMachine
{
    public const NOT_STARTED = 'not_started';

    /**
     * @param  array{state: string, consecutive_failed: int, rounds_passed: int, rounds_failed: int, provisional_on: string|null, mastered_on: string|null}|null  $row  the stored projection, null when not started
     * @return array{state: string, consecutive_failed: int, rounds_passed: int, rounds_failed: int, provisional_on: string|null, mastered_on: string|null, review_due_on: string|null}
     */
    public static function apply(?array $row, bool $passed, string $date, int $struggleAfter = 2, int $reviewDelayDays = 1): array
    {
        $state = $row['state'] ?? self::NOT_STARTED;
        $failed = (int) ($row['consecutive_failed'] ?? 0);
        $roundsPassed = (int) ($row['rounds_passed'] ?? 0);
        $roundsFailed = (int) ($row['rounds_failed'] ?? 0);
        $provisionalOn = $row['provisional_on'] ?? null;
        $masteredOn = $row['mastered_on'] ?? null;

        if ($passed) {
            $roundsPassed++;

            if ($state === 'mastered') {
                $next = ['state' => 'mastered', 'consecutive_failed' => 0, 'provisional_on' => null, 'mastered_on' => $masteredOn];
            } elseif ($state === 'provisional' && $provisionalOn !== null && $date > $provisionalOn) {
                $next = ['state' => 'mastered', 'consecutive_failed' => 0, 'provisional_on' => null, 'mastered_on' => $date];
            } elseif ($state === 'provisional') {
                $next = ['state' => 'provisional', 'consecutive_failed' => 0, 'provisional_on' => $provisionalOn ?? $date, 'mastered_on' => null];
            } else {
                $next = ['state' => 'provisional', 'consecutive_failed' => 0, 'provisional_on' => $date, 'mastered_on' => null];
            }
        } else {
            $roundsFailed++;
            $failed = min(99, $failed + 1);

            if ($failed >= $struggleAfter) {
                $next = ['state' => 'struggling', 'consecutive_failed' => $failed, 'provisional_on' => null, 'mastered_on' => null];
            } elseif ($state === 'mastered') {
                $next = ['state' => 'provisional', 'consecutive_failed' => $failed, 'provisional_on' => $date, 'mastered_on' => null];
            } else {
                $next = ['state' => 'learning', 'consecutive_failed' => $failed, 'provisional_on' => null, 'mastered_on' => null];
            }
        }

        return [
            'state' => $next['state'],
            'consecutive_failed' => $next['consecutive_failed'],
            'rounds_passed' => $roundsPassed,
            'rounds_failed' => $roundsFailed,
            'provisional_on' => $next['provisional_on'],
            'mastered_on' => $next['mastered_on'],
            'review_due_on' => $next['state'] === 'mastered' ? null : self::addDays($date, $reviewDelayDays),
        ];
    }

    /**
     * Folds evidence rows, ordered by occurred_at then id (rows of one
     * transaction share an instant but belong to different concepts), into
     * the projection per concept, including the last evidence row.
     *
     * @param  iterable<array<string, mixed>|object>  $evidence  rows with id, learning_concept_id, passed, local_date and occurred_at
     * @return array<string, array{state: string, consecutive_failed: int, rounds_passed: int, rounds_failed: int, provisional_on: string|null, mastered_on: string|null, review_due_on: string|null, last_evidence_id: string, last_evidence_at: string}>
     */
    public static function fold(iterable $evidence, int $struggleAfter = 2, int $reviewDelayDays = 1): array
    {
        $rows = [];

        foreach ($evidence as $row) {
            $row = (array) $row;
            $rows[] = [
                'id' => (string) $row['id'],
                'concept' => (string) $row['learning_concept_id'],
                'passed' => (bool) $row['passed'],
                'date' => self::date($row['local_date']),
                'at' => self::instant($row['occurred_at']),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['at'], $a['id']] <=> [$b['at'], $b['id']]);

        $projection = [];

        foreach ($rows as $row) {
            $applied = self::apply($projection[$row['concept']] ?? null, $row['passed'], $row['date'], $struggleAfter, $reviewDelayDays);
            $projection[$row['concept']] = [...$applied, 'last_evidence_id' => $row['id'], 'last_evidence_at' => $row['at']];
        }

        return $projection;
    }

    private static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date.' 00:00:00', new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '').$days.' day')->format('Y-m-d');
    }

    private static function date(mixed $value): string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }

    private static function instant(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.u');
        }

        $value = (string) $value;

        return str_contains($value, '.') ? str_pad($value, 26, '0') : $value.'.000000';
    }
}

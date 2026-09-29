<?php

namespace App\Modules\Learning\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads of the child's stars, badges and study days (D-193…D-196, spec
 * §6.14), without locks. Stars and badges belong to the child across
 * institutes; an institute filter joins the earning run. The total is a
 * sum and is never stored.
 */
final class RewardQueries
{
    public function total(string $studentId): int
    {
        return (int) DB::table('learning_star_events')->where('student_user_id', $studentId)->sum('amount');
    }

    /**
     * The stars earned on the local dates from…to (inclusive), optionally
     * only those whose run is at one institute.
     */
    public function week(string $studentId, ?string $instituteId, string $from, string $to): int
    {
        return (int) DB::table('learning_star_events as s')
            ->when($instituteId !== null, fn ($query) => $query->join('learning_runs as r', 'r.id', '=', 's.learning_run_id')->where('r.institute_id', $instituteId))
            ->where('s.student_user_id', $studentId)
            ->whereBetween('s.local_date', [$from, $to])
            ->sum('s.amount');
    }

    /**
     * The badges earned, newest first, optionally only those whose run is at
     * one institute, with the earning run's institute.
     *
     * @return Collection<int, object{id: string, badge_key: string, instance_key: string|null, curriculum_version_id: string|null, local_date: string, occurred_at: string, learning_run_id: string, institute_id: string}>
     */
    public function badges(string $studentId, ?string $instituteId = null): Collection
    {
        return DB::table('learning_badge_awards as b')
            ->join('learning_runs as r', 'r.id', '=', 'b.learning_run_id')
            ->where('b.student_user_id', $studentId)
            ->when($instituteId !== null, fn ($query) => $query->where('r.institute_id', $instituteId))
            ->orderByDesc('b.occurred_at')
            ->orderByDesc('b.id')
            ->get(['b.id', 'b.badge_key', 'b.instance_key', 'b.curriculum_version_id', 'b.local_date', 'b.occurred_at', 'b.learning_run_id', 'r.institute_id']);
    }

    /**
     * The most recent stars, newest first.
     *
     * @return list<array{reason: string, amount: int, date: string}>
     */
    public function recent(string $studentId, int $limit): array
    {
        return DB::table('learning_star_events')
            ->where('student_user_id', $studentId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['reason', 'amount', 'local_date'])
            ->map(fn (object $row): array => ['reason' => (string) $row->reason, 'amount' => (int) $row->amount, 'date' => substr((string) $row->local_date, 0, 10)])
            ->all();
    }

    /**
     * The study dates (D-195): the distinct dates of the student's answers
     * and of their completed runs, newest first.
     *
     * @return list<string>
     */
    public function studyDates(string $studentId): array
    {
        $answers = DB::table('learning_responses')->where('student_user_id', $studentId)->distinct()->pluck('answered_on');
        $runs = DB::table('learning_runs')->where('student_user_id', $studentId)->where('status', 'completed')->whereNotNull('ended_on')->distinct()->pluck('ended_on');

        $dates = $answers->merge($runs)->map(fn (mixed $date): string => substr((string) $date, 0, 10))->unique()->values()->all();
        rsort($dates);

        return $dates;
    }

    /**
     * The stars and badges of one run whose instant is in [from, to]
     * (RunResult.rewards: up to the run's end; AnswerResult.rewards: exactly
     * one transaction's instant). Stars in the order they were written.
     *
     * @return array{stars: list<object>, badges: list<object>}
     */
    public function ofRun(string $runId, string $from, string $to): array
    {
        return [
            'stars' => DB::table('learning_star_events')->where('learning_run_id', $runId)->whereBetween('occurred_at', [$from, $to])
                ->get(['id', 'reason', 'amount', 'occurred_at'])->all(),
            'badges' => DB::table('learning_badge_awards')->where('learning_run_id', $runId)->whereBetween('occurred_at', [$from, $to])
                ->orderBy('occurred_at')->orderBy('id')
                ->get(['id', 'badge_key', 'instance_key', 'curriculum_version_id', 'local_date', 'occurred_at'])->all(),
        ];
    }
}

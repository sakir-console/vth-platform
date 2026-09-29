<?php

namespace App\Modules\Learning\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The row changes shared by the learner writers, always from the
 * transaction's one instant (spec §3.0): expiring an open run with its
 * reason, ending a walk (and expiring its open run with
 * `remediation_ended`), and touching a run. Every change that sets
 * `ended_at` also sets `ended_on` from the same instant.
 */
final class RunTransitions
{
    public static function date(CarbonImmutable $now): string
    {
        return LearnerClock::dateOf($now, (string) config('vth.learning.timezone'));
    }

    public static function expire(string $runId, string $reason, CarbonImmutable $now): void
    {
        $stamp = LearnerClock::stamp($now);

        DB::table('learning_runs')->where('id', $runId)->whereIn('status', ['explaining', 'checking'])->update([
            'status' => 'expired',
            'closed_reason' => $reason,
            'ended_at' => $stamp,
            'ended_on' => self::date($now),
            'updated_at' => $stamp,
        ]);
    }

    /**
     * Ends an active walk (stale, left or resolved) and expires its open run.
     */
    public static function endWalk(string $walkId, string $status, string $resolution, CarbonImmutable $now): void
    {
        $stamp = LearnerClock::stamp($now);

        DB::table('learning_remediations')->where('id', $walkId)->where('status', 'active')->update([
            'status' => $status,
            'resolution' => $resolution,
            'current_learning_concept_id' => null,
            'current_action' => null,
            'current_depth' => null,
            'current_attempt' => null,
            'ended_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        $open = DB::table('learning_runs')->where('learning_remediation_id', $walkId)->whereIn('status', ['explaining', 'checking'])->pluck('id');

        foreach ($open as $runId) {
            self::expire((string) $runId, 'remediation_ended', $now);
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public static function touch(string $runId, CarbonImmutable $now, array $changes = []): void
    {
        $stamp = LearnerClock::stamp($now);

        DB::table('learning_runs')->where('id', $runId)->update([...$changes, 'last_activity_at' => $stamp, 'updated_at' => $stamp]);
    }

    /**
     * Completes a run with its outcome.
     */
    public static function complete(string $runId, string $outcome, CarbonImmutable $now): void
    {
        self::touch($runId, $now, [
            'status' => 'completed',
            'outcome' => $outcome,
            'ended_at' => LearnerClock::stamp($now),
            'ended_on' => self::date($now),
        ]);
    }
}

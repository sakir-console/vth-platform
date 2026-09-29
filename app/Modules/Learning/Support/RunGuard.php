<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The run steps shared by L7, L8 and L9 (spec §4.5, §6.1, §7.2): the run in
 * the student's scope (404), locked FOR UPDATE by primary key, then its walk
 * FOR UPDATE; and the run's usability. A stale walk is ended (its open run
 * expired with `remediation_ended`) and that ending is committed before the
 * refusal: usability() returns a LearnerRefusal for the transaction closure
 * to return. Any other reason refuses at once with 409
 * learning_run.unavailable + `reason`, writing nothing.
 */
final class RunGuard
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly OpenRuns $openRuns,
    ) {}

    public function lock(string $studentId, string $instituteId, StudentEnrollment $current, string $runId): LearningRun
    {
        $run = $this->scope->run($studentId, $instituteId, $current, $runId);
        $locked = LearningRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

        if ($locked->learning_remediation_id !== null) {
            DB::table('learning_remediations')->where('id', $locked->learning_remediation_id)->lockForUpdate()->first(['id']);
        }

        return $locked;
    }

    /**
     * Null when the run may be written to (or is completed: the caller's
     * state rules apply); a LearnerRefusal after a stale walk was ended.
     */
    public function usability(LearningRun $run, StudentEnrollment $current, CarbonImmutable $now): ?LearnerRefusal
    {
        $status = $run->status->value;

        if ($status === 'expired') {
            throw self::unavailable((string) $run->closed_reason?->value);
        }

        if ($status === 'completed') {
            return null;
        }

        if ($run->learning_remediation_id !== null) {
            $walk = DB::table('learning_remediations')->where('id', $run->learning_remediation_id)->first();
            $ending = $walk !== null && $walk->status === 'active' ? $this->openRuns->walkEnding($walk, $current) : null;

            if ($ending !== null) {
                RunTransitions::endWalk((string) $walk->id, $ending['status'], $ending['resolution'], $now);

                return new LearnerRefusal(self::unavailable('remediation_ended'));
            }
        }

        $reason = $this->openRuns->reason($run, $current, $now);

        if ($reason !== null) {
            throw self::unavailable($reason);
        }

        return null;
    }

    public static function unavailable(string $reason): RefusedRequest
    {
        return new RefusedRequest(ApiErrorCode::LearningRunUnavailable, 409, ['reason' => $reason]);
    }

    public static function invalidStep(LearningRun $run): RefusedRequest
    {
        return new RefusedRequest(ApiErrorCode::LearningRunInvalidStep, 409, [
            'status' => $run->status->value,
            'current_variant' => $run->current_variant?->value,
        ]);
    }
}

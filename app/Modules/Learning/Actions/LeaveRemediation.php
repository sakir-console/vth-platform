<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\RunTransitions;
use Carbon\CarbonImmutable;

/**
 * L14: the child leaves the foundation walk (spec §6.8). After W0, the walk
 * in scope is locked FOR UPDATE (404). An active walk becomes `abandoned` /
 * `left` with its pointer cleared and its open run expired
 * (`remediation_ended`); a stale one is ended by its staleness instead
 * (`superseded` / `curriculum_changed` or `abandoned` /
 * `enrollment_changed`). State-idempotent: an ended walk answers as it is.
 */
final class LeaveRemediation
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly OpenRuns $openRuns,
    ) {}

    /**
     * @return array{walk: LearningRemediation, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $remediationId): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $instituteId, $remediationId): array {
            $walk = $this->scope->remediation($student->id, $instituteId, $current, $remediationId);
            $walk = LearningRemediation::query()->whereKey($walk->id)->lockForUpdate()->firstOrFail();

            if ($walk->status->value === 'active') {
                $ending = $this->openRuns->walkEnding($walk, $current) ?? ['status' => 'abandoned', 'resolution' => 'left'];
                RunTransitions::endWalk($walk->id, $ending['status'], $ending['resolution'], $now);
            }

            return ['walk' => LearningRemediation::query()->findOrFail($walk->id), 'now' => $now, 'enrollment' => $current];
        });
    }
}

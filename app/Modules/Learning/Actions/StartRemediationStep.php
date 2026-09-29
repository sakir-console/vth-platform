<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\Pointer;
use App\Modules\Learning\Support\RewardLedger;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunStarts;
use App\Modules\Learning\Support\RunTransitions;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * L13: opens the run of the walk's current step (spec §6.8, §7.2), after
 * W0:
 *
 * - the start-key replay (run keys are shared with L4 and L5): a run of
 *   this walk is replayed, any other target is 422 learning.key_reused;
 * - the walk in scope, locked FOR UPDATE (404); it must be active (409
 *   learning_remediation.inactive + status);
 * - a stale walk is ended (and committed): 200 {run: null};
 * - the open usable run of `walk:<id>` is resumed (200);
 * - otherwise advance() runs again (material may have vanished, which
 *   appends skips). A walk it ends answers 200 {run: null}; when it ends
 *   `foundation_fixed` (the relearn material vanished after a learn step
 *   passed), RewardLedger::afterWalkResolved() writes the foundation star
 *   and the first-time badge in this transaction;
 * - otherwise the run for the pointer is created from its material (probe:
 *   check-only with round 1 drawn; learn and relearn: a full lesson run),
 *   after shared locks on its content parents (a version withdrawn
 *   meanwhile → 409 resource.conflict, nothing written). 201.
 */
final class StartRemediationStep
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly RunStarts $starts,
        private readonly OpenRuns $openRuns,
        private readonly AdvanceRemediation $advance,
        private readonly StartCheckRound $rounds,
        private readonly RewardLedger $ledger,
    ) {}

    /**
     * @return array{run: LearningRun|null, walk: LearningRemediation, created: bool, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $remediationId, string $startKey, string $locale): array
    {
        $remediationId = strtolower($remediationId);

        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $instituteId, $remediationId, $startKey, $locale): array {
            $result = fn (?LearningRun $run, bool $created, bool $replayed): array => [
                'run' => $run === null ? null : LearningRun::query()->findOrFail($run->id),
                'walk' => LearningRemediation::query()->findOrFail($remediationId),
                'created' => $created, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current,
            ];

            $replay = $this->starts->replay($student->id, $startKey, $current, fn (LearningRun $run): bool => $run->learning_remediation_id === $remediationId);

            if ($replay !== null) {
                return $result($replay, false, true);
            }

            $walk = $this->scope->remediation($student->id, $instituteId, $current, $remediationId);
            $walk = LearningRemediation::query()->whereKey($walk->id)->lockForUpdate()->firstOrFail();

            if ($walk->status->value !== 'active') {
                throw new RefusedRequest(ApiErrorCode::LearningRemediationInactive, 409, ['status' => $walk->status->value]);
            }

            $ending = $this->openRuns->walkEnding($walk, $current);

            if ($ending !== null) {
                RunTransitions::endWalk($walk->id, $ending['status'], $ending['resolution'], $now);

                return $result(null, false, false);
            }

            $open = $this->starts->openRun($student->id, 'walk:'.$walk->id, $current, $now);

            if ($open !== null) {
                return $result($open, false, false);
            }

            [$state, $count] = $this->advance->replay($walk);
            $oracle = $this->advance->oracle($walk);
            $resolution = $this->advance->advance($walk, $state, $count, $oracle, $now);

            if ($resolution !== null) {
                if ($resolution === 'foundation_fixed') {
                    $this->ledger->afterWalkResolved(LearningRemediation::query()->findOrFail($walk->id), $now);
                }

                return $result(null, false, false);
            }

            $walk = LearningRemediation::query()->findOrFail($walk->id);
            $pointer = new Pointer((string) $walk->current_action?->value, (string) $walk->current_learning_concept_id, (int) $walk->current_depth, (int) $walk->current_attempt);
            $material = $oracle->materialFor($pointer) ?? throw new RefusedRequest(ApiErrorCode::Conflict, 409);
            $status = $this->locks->contentParents($walk->curriculum_id, $walk->curriculum_version_id, $material['content_id'], $material['content_version_id']);

            if ($status !== 'published' && $status !== 'superseded') {
                throw new RefusedRequest(ApiErrorCode::Conflict, 409);
            }

            $probe = $pointer->action === Pointer::PROBE;
            $run = RunStarts::insert($current, ClassSubject::query()->findOrFail($walk->class_subject_id), [
                'curriculum_id' => $walk->curriculum_id,
                'curriculum_version_id' => $walk->curriculum_version_id,
                'content_id' => $material['content_id'],
                'content_anchor' => $material['anchor'],
                'content_version_id' => $material['content_version_id'],
                'kind' => $probe ? 'probe' : 'lesson',
                'mode' => $probe ? 'check_only' : 'full',
                'focus' => $pointer->concept,
                'remediation_id' => $walk->id,
                'max_rounds' => $probe ? 1 : RunStarts::maxRounds((string) DB::table('contents')->where('id', $material['content_id'])->value('kind')),
                'start_key' => $startKey,
            ], $now);

            if ($probe) {
                $this->rounds->draw($run, RunContent::load($run, $locale), $current, $now, 1);
            }

            return $result($run, true, false);
        });
    }
}

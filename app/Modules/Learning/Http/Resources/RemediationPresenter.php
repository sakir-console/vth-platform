<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Actions\AdvanceRemediation;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerTime;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\RemediationWalker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The foundation walk shapes of §9.1: Remediation and RemediationStepStart.
 * Every concept is a ConceptRef of the walk's pinned curriculum version.
 *
 * - `stale`: an active walk whose class or curriculum version changed (it
 *   is ended by the next write that touches it);
 * - `path`: the root, then the open frames of the replayed steps (deepest
 *   last);
 * - `steps`: the latest `vth.learning.remediation_steps_shown` (30) steps,
 *   seq ascending;
 * - `next`: the stored pointer of an active walk, with its open usable run.
 */
final class RemediationPresenter
{
    public function __construct(
        private readonly ConceptRefPresenter $refs,
        private readonly OpenRuns $openRuns,
        private readonly LearningRunPresenter $runs,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function remediation(LearningRemediation $walk, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $versionId = $walk->curriculum_version_id;
        $classSubject = ClassSubject::query()->with('subject')->findOrFail($walk->class_subject_id);
        $active = $walk->status->value === 'active';
        $steps = DB::table('learning_remediation_steps')->where('learning_remediation_id', $walk->id)->orderBy('seq')
            ->get(['seq', 'learning_concept_id', 'depth', 'outcome', 'occurred_at']);
        $state = RemediationWalker::replay(AdvanceRemediation::graph($versionId), $walk->root_learning_concept_id, $steps->all());
        $shown = $steps->slice(-max(1, (int) config('vth.learning.remediation_steps_shown')))->values();

        return [
            'id' => $walk->id,
            'class_subject_id' => $walk->class_subject_id,
            'subject' => AcademicPresenter::subject($classSubject->subject),
            'status' => $walk->status->value,
            'resolution' => $walk->resolution?->value,
            'root' => $this->refs->ref($versionId, $walk->root_learning_concept_id, $locale),
            'stale' => $active && $this->openRuns->walkEnding($walk, $current) !== null,
            'path' => array_values(array_filter(array_map(
                fn (object $frame): ?array => $this->refs->ref($versionId, $frame->concept, $locale),
                $state->frames === [] ? [(object) ['concept' => $walk->root_learning_concept_id]] : $state->frames,
            ))),
            'steps' => $shown->map(fn (object $step): array => [
                'seq' => (int) $step->seq,
                'concept' => $this->refs->ref($versionId, (string) $step->learning_concept_id, $locale),
                'depth' => (int) $step->depth,
                'outcome' => (string) $step->outcome,
                'occurred_at' => LearnerTime::iso($step->occurred_at),
            ])->all(),
            'next' => $active && $walk->current_action !== null ? [
                'action' => $walk->current_action->value,
                'concept' => $this->refs->ref($versionId, $walk->current_learning_concept_id, $locale),
                'depth' => (int) $walk->current_depth,
                'attempt' => (int) $walk->current_attempt,
                'open_run_id' => $this->openRunId($walk, $current, $instant),
            ] : null,
            'started_at' => LearnerTime::iso($walk->started_at),
            'ended_at' => LearnerTime::iso($walk->ended_at),
        ];
    }

    /**
     * A RemediationStepStart: the step's run (null when the walk ended) and
     * the walk.
     *
     * @return array{run: array<string, mixed>|null, remediation: array<string, mixed>}
     */
    public function stepStart(?LearningRun $run, LearningRemediation $walk, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        return [
            'run' => $run === null ? null : $this->runs->run($run, $current, $instant, $locale),
            'remediation' => $this->remediation($walk, $current, $instant, $locale),
        ];
    }

    /**
     * The walk's open run while it can still be answered, else null.
     */
    private function openRunId(LearningRemediation $walk, ?StudentEnrollment $current, CarbonImmutable $instant): ?string
    {
        $run = LearningRun::query()->where('student_user_id', $walk->student_user_id)->where('open_target', 'walk:'.$walk->id)->first();

        return $run !== null && $this->openRuns->reason($run, $current, $instant) === null ? $run->id : null;
    }
}

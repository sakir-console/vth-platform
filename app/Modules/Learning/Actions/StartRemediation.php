<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerRefusal;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\RemediationWalker;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VersionConcepts;
use App\Modules\Learning\Support\WalkOracle;
use App\Modules\Learning\Support\WalkState;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * L11: starts the foundation walk of a struggling concept (D-164, spec
 * §6.8, §7.2), after W0:
 *
 * 1. the start-key replay (the student's walk with this key: replayed in
 *    the current session class when its target matches, else 422
 *    learning.key_reused; 404 in another session class);
 * 2. the class subject of the current class (404), then every active walk
 *    of the student for its subject, whatever its institute or class: a
 *    walk out of scope is abandoned (enrollment_changed), a walk pinned to
 *    an older curriculum version is superseded (curriculum_changed), and
 *    its open run expired. These endings are committed whatever follows:
 *    every later refusal is returned as a LearnerRefusal;
 * 3. a remaining active walk: the same root answers 200 with it, another
 *    root 409 learning_remediation.active_exists + remediation_id;
 * 4. the concept conditions, as 422 learning_remediation.not_needed +
 *    reason (not_in_curriculum, not_struggling, no_prerequisites,
 *    no_material, cooldown);
 * 5.–7. the walk, pinned to the current version, with its origin lesson,
 *    and advance() in the same transaction with the same oracle, so it
 *    stops at a probe (a walk it ends at once is still created, 201).
 */
final class StartRemediation
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly OpenRuns $openRuns,
        private readonly ConceptMaterial $material,
        private readonly AdvanceRemediation $advance,
    ) {}

    /**
     * @return array{walk: LearningRemediation, created: bool, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $classSubjectId, string $conceptId, string $startKey): array
    {
        $classSubjectId = strtolower($classSubjectId);
        $conceptId = strtolower($conceptId);

        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $classSubjectId, $conceptId, $startKey): mixed {
            $result = fn (LearningRemediation $walk, bool $created, bool $replayed): array => [
                'walk' => LearningRemediation::query()->findOrFail($walk->id), 'created' => $created, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current,
            ];

            $replay = LearningRemediation::query()->where('student_user_id', $student->id)->where('start_key', $startKey)->first();

            if ($replay !== null) {
                if ($replay->session_class_id !== $current->session_class_id) {
                    throw new NotFoundHttpException;
                }

                if ($replay->class_subject_id !== $classSubjectId || $replay->root_learning_concept_id !== $conceptId) {
                    throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
                }

                return $result($replay, false, true);
            }

            $classSubject = $this->scope->classSubject($current, $classSubjectId);
            $this->endLeftBehind($student->id, $classSubject, $current, $now);

            $active = LearningRemediation::query()->where('student_user_id', $student->id)->where('subject_id', $classSubject->subject_id)
                ->where('status', 'active')->first();

            if ($active !== null) {
                return $active->root_learning_concept_id === $conceptId
                    ? $result($active, false, false)
                    : LearnerRefusal::of(ApiErrorCode::LearningRemediationActiveExists, 409, ['remediation_id' => $active->id]);
            }

            $curriculum = $this->scope->curriculum($classSubject);
            $version = $this->scope->currentVersion($curriculum);

            if ($curriculum === null || $version === null) {
                return self::notNeeded('not_in_curriculum');
            }

            $concepts = VersionConcepts::load($version->id);
            $origin = $this->origin($student->id, $classSubject->id, $curriculum->id, $conceptId);
            $oracle = new WalkOracle($this->material, $student->id, $curriculum->id, $version->id, $origin['content_id'] ?? null);
            $reason = $this->refusal($student->id, $concepts, $oracle, $conceptId);

            if ($reason !== null) {
                return self::notNeeded($reason);
            }

            $this->locks->contentParents($curriculum->id, $version->id, $origin['content_id'] ?? null);

            $advanced = RemediationWalker::advance(
                WalkState::start($conceptId, $concepts->graph()),
                $oracle,
                (int) config('vth.learning.remediation_max_depth'),
                (int) config('vth.learning.remediation_max_probes'),
                (int) config('vth.learning.remediation_learn_attempts'),
            );
            $walk = $this->insert($current, $classSubject, $curriculum->id, $version->id, $conceptId, $origin, $startKey, $advanced['state'], $advanced['resolution'], $now);
            $this->advance->append($walk, 0, $advanced['steps'], $now);

            return $result($walk, true, false);
        });
    }

    /**
     * Step 2: ends every active walk of the student for the subject that is
     * out of scope or stale (no step is appended; its open run is expired).
     */
    private function endLeftBehind(string $studentId, ClassSubject $classSubject, StudentEnrollment $current, CarbonImmutable $now): void
    {
        $walks = DB::table('learning_remediations')->where('student_user_id', $studentId)->where('subject_id', $classSubject->subject_id)
            ->where('status', 'active')->get();

        foreach ($walks as $walk) {
            $ending = $this->openRuns->walkEnding($walk, $current);

            if ($ending !== null) {
                RunTransitions::endWalk((string) $walk->id, $ending['status'], $ending['resolution'], $now);
            }
        }
    }

    /**
     * Step 4: why a walk is not needed for the concept, or null. The
     * conditions of the offer (FoundationOffers), each with its reason.
     */
    private function refusal(string $studentId, VersionConcepts $concepts, WalkOracle $oracle, string $conceptId): ?string
    {
        if (! $concepts->has($conceptId)) {
            return 'not_in_curriculum';
        }

        if ($oracle->state($conceptId) !== 'struggling') {
            return 'not_struggling';
        }

        $prerequisites = $concepts->prerequisites($conceptId);

        if ($prerequisites === []) {
            return 'no_prerequisites';
        }

        $checkable = array_filter($prerequisites, fn (string $id): bool => ! $oracle->mastered($id) && $oracle->probeMaterial($id));

        if ($checkable === []) {
            return 'no_material';
        }

        $failedAt = DB::table('learning_concept_evidence')->where('student_user_id', $studentId)->where('learning_concept_id', $conceptId)
            ->where('passed', false)->max('occurred_at');
        $cooling = DB::table('learning_remediations')->where('student_user_id', $studentId)->where('root_learning_concept_id', $conceptId)
            ->where('status', 'resolved')
            ->when($failedAt !== null, fn ($query) => $query->where('ended_at', '>=', $failedAt))
            ->exists();

        return $cooling ? 'cooldown' : null;
    }

    /**
     * Step 6: the content of the student's most recent plain lesson run in
     * this class subject whose pinned version has questions tagged with the
     * root, else none.
     *
     * @return array{content_id: string, anchor: string}|null
     */
    private function origin(string $studentId, string $classSubjectId, string $curriculumId, string $conceptId): ?array
    {
        $run = DB::table('learning_runs as r')
            ->where('r.student_user_id', $studentId)
            ->where('r.class_subject_id', $classSubjectId)
            ->where('r.curriculum_id', $curriculumId)
            ->where('r.kind', 'lesson')
            ->whereNull('r.learning_remediation_id')
            ->whereExists(fn ($query) => $query->from('content_check_question_concepts as t')
                ->whereColumn('t.content_version_id', 'r.content_version_id')
                ->where('t.learning_concept_id', $conceptId))
            ->orderByDesc('r.started_at')
            ->orderByDesc('r.id')
            ->first(['r.content_id', 'r.content_anchor']);

        return $run === null ? null : ['content_id' => (string) $run->content_id, 'anchor' => (string) $run->content_anchor];
    }

    /**
     * Step 5: the walk, pinned to the current version with its scope from
     * the current enrolment and class subject, stored as advance() left it.
     *
     * @param  array{content_id: string, anchor: string}|null  $origin
     */
    private function insert(StudentEnrollment $current, ClassSubject $classSubject, string $curriculumId, string $versionId, string $rootId, ?array $origin, string $startKey, WalkState $state, ?string $resolution, CarbonImmutable $now): LearningRemediation
    {
        $id = strtolower((string) Str::ulid());
        $stamp = LearnerClock::stamp($now);
        $pointer = RemediationWalker::pointer($state);

        DB::table('learning_remediations')->insert([
            'id' => $id,
            'student_user_id' => $current->student_user_id,
            'institute_id' => $current->institute_id,
            'academic_session_id' => $current->academic_session_id,
            'session_class_id' => $current->session_class_id,
            'student_enrollment_id' => $current->id,
            'class_subject_id' => $classSubject->id,
            'academic_level_id' => $classSubject->academic_level_id,
            'subject_id' => $classSubject->subject_id,
            'curriculum_id' => $curriculumId,
            'curriculum_version_id' => $versionId,
            'root_learning_concept_id' => $rootId,
            'origin_content_id' => $origin['content_id'] ?? null,
            'origin_content_anchor' => $origin['anchor'] ?? null,
            'status' => $state->ended ? 'resolved' : 'active',
            'resolution' => $state->ended ? $resolution : null,
            'current_learning_concept_id' => $pointer?->concept,
            'current_action' => $pointer?->action,
            'current_depth' => $pointer?->depth,
            'current_attempt' => $pointer?->attempt,
            'probes_used' => $state->probesUsed,
            'start_key' => $startKey,
            'started_at' => $stamp,
            'ended_at' => $state->ended ? $stamp : null,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return LearningRemediation::query()->findOrFail($id);
    }

    private static function notNeeded(string $reason): LearnerRefusal
    {
        return LearnerRefusal::of(ApiErrorCode::LearningRemediationNotNeeded, 422, ['reason' => $reason]);
    }
}

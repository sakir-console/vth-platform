<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerRefusal;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\PracticeOffers;
use App\Modules\Learning\Support\RunStarts;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VersionConcepts;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * P1: starts, resumes or replays the child's targeted practice of one
 * misconception (D-206, spec §4.5, §5.5 Start), in the exact order:
 *
 * 1. W0 (the profile, `$now`, institute.learning.use, the current enrolment);
 * 2. the start-key replay in the shared run key space (200, replayed);
 * 3. the class subject of the current class, its curriculum and current
 *    version V (404);
 * 4. the misconception in V's catalogue (422 at `learning_misconception_id`);
 * 5. the child's open practice runs of it: a usable one is resumed (200,
 *    not replayed), unusable ones are expired (committed even when a later
 *    step refuses);
 * 6. the child's own observations: not `recurring` → 409
 *    learning_practice.not_offered (`not_recurring`);
 * 7. today's practice runs: one of this misconception → `practised_today`;
 *    `vth.practice.per_day` or more → `daily_limit`;
 * 8. practice material under V (409 learning.no_material);
 * 9. the open run of the practice content (resumed when usable);
 * 10. shared locks on the content parents (a version withdrawn meanwhile →
 *     409 resource.conflict);
 * 11. the new run: `practice`, `full`, the target's concept as its focus,
 *     one round, explaining its primary deck (201).
 *
 * The open run is resumed before the offer checks, so a child's own open
 * practice run is always resumable (C42).
 */
final class StartPracticeRun
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly RunStarts $starts,
        private readonly OpenRuns $openRuns,
        private readonly ConceptMaterial $material,
    ) {}

    /**
     * @return array{run: LearningRun, created: bool, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $classSubjectId, string $misconceptionId, string $startKey): array
    {
        $classSubjectId = strtolower($classSubjectId);
        $misconceptionId = strtolower($misconceptionId);

        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $classSubjectId, $misconceptionId, $startKey): mixed {
            $result = fn (LearningRun $run, bool $created, bool $replayed): array => ['run' => $run, 'created' => $created, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current];
            $expired = false;
            $refuse = function (ApiErrorCode $code, int $status, array $extra = []) use (&$expired): LearnerRefusal {
                if (! $expired) {
                    throw new RefusedRequest($code, $status, $extra);
                }

                return LearnerRefusal::of($code, $status, $extra);
            };

            $replay = $this->starts->replay($student->id, $startKey, $current, fn (LearningRun $run): bool => $run->kind->value === 'practice'
                && $run->focus_misconception_id === $misconceptionId
                && $run->class_subject_id === $classSubjectId);

            if ($replay !== null) {
                return $result($replay, false, true);
            }

            $classSubject = $this->scope->classSubject($current, $classSubjectId);
            $curriculum = $this->scope->curriculum($classSubject) ?? throw new NotFoundHttpException;
            $version = $this->scope->currentVersion($curriculum) ?? throw new NotFoundHttpException;

            if (! VersionConcepts::load($version->id)->hasMisconception($misconceptionId)) {
                throw ValidationException::withMessages(['learning_misconception_id' => [(string) __('learning.validation.misconception_not_in_class')]]);
            }

            $open = LearningRun::query()
                ->where('student_user_id', $student->id)
                ->where('kind', 'practice')
                ->where('focus_misconception_id', $misconceptionId)
                ->whereIn('status', ['explaining', 'checking'])
                ->orderByDesc('last_activity_at')
                ->orderByDesc('id')
                ->get();
            $reasons = $this->openRuns->reasons($open, $current, $now);

            foreach ($open as $run) {
                if ($reasons[$run->id] === null && $run->class_subject_id === $classSubjectId) {
                    return $result($run, false, false);
                }
            }

            foreach ($open as $run) {
                RunTransitions::expire($run->id, $reasons[$run->id] ?? 'enrollment_changed', $now);
                $expired = true;
            }

            $date = RunTransitions::date($now);
            $state = PracticeOffers::states($student->id, [$misconceptionId], $date)[$misconceptionId] ?? null;

            if (($state['state'] ?? null) !== 'recurring') {
                return $refuse(ApiErrorCode::LearningPracticeNotOffered, 409, ['reason' => 'not_recurring']);
            }

            $today = LearningRun::query()->where('student_user_id', $student->id)->where('kind', 'practice')->where('started_on', $date)
                ->pluck('focus_misconception_id')->map(fn (mixed $id): string => (string) $id)->all();

            if (count(array_keys($today, $misconceptionId, true)) >= (int) config('vth.practice.per_misconception_per_day')) {
                return $refuse(ApiErrorCode::LearningPracticeNotOffered, 409, ['reason' => 'practised_today']);
            }

            if (count($today) >= (int) config('vth.practice.per_day')) {
                return $refuse(ApiErrorCode::LearningPracticeNotOffered, 409, ['reason' => 'daily_limit']);
            }

            $material = $this->material->practice($curriculum->id, $version->id, $misconceptionId);

            if ($material === null) {
                return $refuse(ApiErrorCode::LearningNoMaterial, 409);
            }

            $existing = LearningRun::query()->where('student_user_id', $student->id)->where('open_target', 'lesson:'.$material['content_id'])->exists();
            $resumed = $this->starts->openRun($student->id, 'lesson:'.$material['content_id'], $current, $now);

            if ($resumed !== null) {
                return $result($resumed, false, false);
            }

            $expired = $expired || $existing;
            $status = $this->locks->contentParents($curriculum->id, $version->id, $material['content_id'], $material['content_version_id']);

            if ($status !== 'published' && $status !== 'superseded') {
                return $refuse(ApiErrorCode::Conflict, 409);
            }

            $run = RunStarts::insert($current, $classSubject, [
                'curriculum_id' => $curriculum->id,
                'curriculum_version_id' => $version->id,
                'content_id' => $material['content_id'],
                'content_anchor' => $material['anchor'],
                'content_version_id' => $material['content_version_id'],
                'kind' => 'practice',
                'mode' => 'full',
                'focus' => $material['learning_concept_id'],
                'focus_misconception_id' => $misconceptionId,
                'remediation_id' => null,
                'max_rounds' => 1,
                'start_key' => $startKey,
            ], $now);

            return $result($run, true, false);
        });
    }
}

<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunStarts;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VersionConcepts;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * L5: starts, resumes or replays the next-day refresher of one concept
 * (D-163, spec §6.7). After W0 and the start-key replay: the class subject
 * of the current class (404); the concept in its current curriculum
 * version V (422 at `learning_concept_id`); due on the transaction's date
 * (409 learning_review.not_due + `due_on`); review material under V (409
 * learning.no_material); the open run of `review:<concept>` (resumed when
 * usable). The new run uses a placed refresher tagged with the concept
 * (full: explanation then check) or else a placed lesson's questions for
 * it (check only, round 1 drawn at once). A version withdrawn while the
 * start waited on its locks answers 409 resource.conflict.
 */
final class StartReviewRun
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly RunStarts $starts,
        private readonly ConceptMaterial $material,
        private readonly StartCheckRound $rounds,
    ) {}

    /**
     * @return array{run: LearningRun, created: bool, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $classSubjectId, string $conceptId, string $startKey, string $locale): array
    {
        $classSubjectId = strtolower($classSubjectId);

        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $classSubjectId, $conceptId, $startKey, $locale): array {
            $result = fn (LearningRun $run, bool $created, bool $replayed): array => ['run' => $run, 'created' => $created, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current];

            $replay = $this->starts->replay($student->id, $startKey, $current, fn (LearningRun $run): bool => $run->kind->value === 'review'
                && $run->focus_learning_concept_id === $conceptId
                && $run->class_subject_id === $classSubjectId);

            if ($replay !== null) {
                return $result($replay, false, true);
            }

            $classSubject = $this->scope->classSubject($current, $classSubjectId);
            $curriculum = $this->scope->curriculum($classSubject) ?? throw new NotFoundHttpException;
            $version = $this->scope->currentVersion($curriculum) ?? throw new NotFoundHttpException;

            if (! VersionConcepts::load($version->id)->has($conceptId)) {
                throw ValidationException::withMessages(['learning_concept_id' => [(string) __('learning.validation.concept_not_in_class')]]);
            }

            $dueOn = DB::table('learning_concept_mastery')->where('student_user_id', $student->id)->where('learning_concept_id', $conceptId)->value('review_due_on');
            $dueOn = $dueOn === null ? null : substr((string) $dueOn, 0, 10);

            if ($dueOn === null || $dueOn > RunTransitions::date($now)) {
                throw new RefusedRequest(ApiErrorCode::LearningReviewNotDue, 409, ['due_on' => $dueOn]);
            }

            $material = $this->material->review($curriculum->id, $version->id, $conceptId)
                ?? throw new RefusedRequest(ApiErrorCode::LearningNoMaterial, 409);

            $open = $this->starts->openRun($student->id, 'review:'.$conceptId, $current, $now);

            if ($open !== null) {
                return $result($open, false, false);
            }

            $status = $this->locks->contentParents($curriculum->id, $version->id, $material['content_id'], $material['content_version_id']);

            if ($status !== 'published' && $status !== 'superseded') {
                throw new RefusedRequest(ApiErrorCode::Conflict, 409);
            }

            $run = RunStarts::insert($current, $classSubject, [
                'curriculum_id' => $curriculum->id,
                'curriculum_version_id' => $version->id,
                'content_id' => $material['content_id'],
                'content_anchor' => $material['anchor'],
                'content_version_id' => $material['content_version_id'],
                'kind' => 'review',
                'mode' => $material['mode'],
                'focus' => $conceptId,
                'remediation_id' => null,
                'max_rounds' => 1,
                'start_key' => $startKey,
            ], $now);

            if ($material['mode'] === 'check_only') {
                $this->rounds->draw($run, RunContent::load($run, $locale), $current, $now, 1);
                $run = LearningRun::query()->findOrFail($run->id);
            }

            return $result($run, true, false);
        });
    }
}

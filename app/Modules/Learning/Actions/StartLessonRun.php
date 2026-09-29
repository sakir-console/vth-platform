<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\RunStarts;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * L4: starts, resumes or replays the student's lesson run of a placed
 * lesson (spec §6.1, §6.2, §7.2). After W0: the start-key replay (before
 * any scope check, so a retry after a withdrawal still replays), the class
 * subject of the current class and the placed version (404), the open run
 * of `lesson:<content>` (resumed when usable, expired otherwise), shared
 * locks on the content parents (a version withdrawn meanwhile → 404,
 * nothing written), then the new run: full, explaining its primary
 * variant, two rounds for a lesson and one for a refresher.
 */
final class StartLessonRun
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly LearnerScope $scope,
        private readonly RunStarts $starts,
    ) {}

    /**
     * @return array{run: LearningRun, created: bool, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $classSubjectId, string $contentId, string $startKey): array
    {
        $classSubjectId = strtolower($classSubjectId);
        $contentId = strtolower($contentId);

        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $classSubjectId, $contentId, $startKey): array {
            $result = fn (LearningRun $run, bool $created, bool $replayed): array => ['run' => $run, 'created' => $created, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current];

            $replay = $this->starts->replay($student->id, $startKey, $current, fn (LearningRun $run): bool => $run->kind->value === 'lesson'
                && $run->learning_remediation_id === null
                && $run->content_id === $contentId
                && $run->class_subject_id === $classSubjectId);

            if ($replay !== null) {
                return $result($replay, false, true);
            }

            $classSubject = $this->scope->classSubject($current, $classSubjectId);
            $placed = $this->scope->placedLesson($classSubject, $contentId);
            $version = $placed['version'];

            $open = $this->starts->openRun($student->id, 'lesson:'.$contentId, $current, $now);

            if ($open !== null) {
                return $result($open, false, false);
            }

            $status = $this->locks->contentParents($version->curriculum_id, $placed['current']->id, $contentId, $version->id);

            if ($status !== 'published' && $status !== 'superseded') {
                throw new NotFoundHttpException;
            }

            $run = RunStarts::insert($current, $classSubject, [
                'curriculum_id' => $version->curriculum_id,
                'curriculum_version_id' => $placed['current']->id,
                'content_id' => $contentId,
                'content_anchor' => $version->anchor->value,
                'content_version_id' => $version->id,
                'kind' => 'lesson',
                'mode' => 'full',
                'focus' => null,
                'remediation_id' => null,
                'max_rounds' => RunStarts::maxRounds($version->content->kind->value),
                'start_key' => $startKey,
            ], $now);

            return $result($run, true, false);
        });
    }
}

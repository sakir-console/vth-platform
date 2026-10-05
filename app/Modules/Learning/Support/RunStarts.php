<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The steps every run-creating writer shares (L4, L5, L13; spec §4.5,
 * §6.1, §7.2, §7.5), under the profile lock:
 *
 * - replay(): the student's run with this start key, looked up before any
 *   scope check. In the current session class it is replayed when its
 *   target matches, otherwise 422 learning.key_reused; in another session
 *   class it answers 404. Start keys are shared by L4, L5 and L13.
 * - openRun(): the open run of a target (`lesson:<content>`,
 *   `review:<concept>`, `walk:<id>`), unscoped: it is resumed when usable,
 *   and otherwise expired with its reason before the new insert.
 * - insert(): the new run, from the current enrolment and class subject,
 *   with every learner instant from `$now`.
 */
final class RunStarts
{
    public function __construct(private readonly OpenRuns $openRuns) {}

    /**
     * @param  Closure(LearningRun): bool  $matches  whether the stored run is this command's target
     */
    public function replay(string $studentId, string $startKey, StudentEnrollment $current, Closure $matches): ?LearningRun
    {
        $run = LearningRun::query()->where('student_user_id', $studentId)->where('start_key', $startKey)->first();

        if ($run === null) {
            return null;
        }

        if ($run->session_class_id !== $current->session_class_id) {
            throw new NotFoundHttpException;
        }

        if (! $matches($run)) {
            throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
        }

        return $run;
    }

    /**
     * The usable open run of a target, or null after expiring an unusable one.
     */
    public function openRun(string $studentId, string $target, StudentEnrollment $current, CarbonImmutable $now): ?LearningRun
    {
        $run = LearningRun::query()->where('student_user_id', $studentId)->where('open_target', $target)->first();

        if ($run === null) {
            return null;
        }

        $reason = $this->openRuns->reason($run, $current, $now);

        if ($reason === null) {
            return $run;
        }

        RunTransitions::expire($run->id, $reason, $now);

        return null;
    }

    /**
     * Inserts a new run: a `full` run starts explaining its primary variant;
     * a `check_only` run starts checking (its first round is drawn next).
     *
     * A practice run (Phase 5, D-206) also names its target misconception
     * (`focus_misconception_id`); every other kind leaves it out (null).
     *
     * @param  array{curriculum_id: string, curriculum_version_id: string, content_id: string, content_anchor: string, content_version_id: string, kind: string, mode: string, focus: string|null, remediation_id: string|null, max_rounds: int, start_key: string, focus_misconception_id?: string|null}  $run
     */
    public static function insert(StudentEnrollment $current, ClassSubject $classSubject, array $run, CarbonImmutable $now): LearningRun
    {
        $id = strtolower((string) Str::ulid());
        $stamp = LearnerClock::stamp($now);
        $full = $run['mode'] === 'full';

        DB::table('learning_runs')->insert([
            'id' => $id,
            'student_user_id' => $current->student_user_id,
            'institute_id' => $current->institute_id,
            'academic_session_id' => $current->academic_session_id,
            'session_class_id' => $current->session_class_id,
            'student_enrollment_id' => $current->id,
            'class_subject_id' => $classSubject->id,
            'academic_level_id' => $classSubject->academic_level_id,
            'subject_id' => $classSubject->subject_id,
            'curriculum_id' => $run['curriculum_id'],
            'curriculum_version_id' => $run['curriculum_version_id'],
            'content_id' => $run['content_id'],
            'content_anchor' => $run['content_anchor'],
            'content_version_id' => $run['content_version_id'],
            'kind' => $run['kind'],
            'mode' => $run['mode'],
            'focus_learning_concept_id' => $run['focus'],
            'focus_misconception_id' => $run['focus_misconception_id'] ?? null,
            'learning_remediation_id' => $run['remediation_id'],
            'status' => $full ? 'explaining' : 'checking',
            'current_variant' => $full ? 'primary' : null,
            'variants_seen_mask' => $full ? VariantSequence::bit('primary') : 0,
            'explain_again_count' => 0,
            'round_number' => 0,
            'max_rounds' => $run['max_rounds'],
            'start_key' => $run['start_key'],
            'started_on' => RunTransitions::date($now),
            'started_at' => $stamp,
            'last_activity_at' => $stamp,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return LearningRun::query()->findOrFail($id);
    }

    /**
     * The number of rounds a lesson run of this content kind allows.
     */
    public static function maxRounds(string $contentKind): int
    {
        return (int) config($contentKind === 'lesson' ? 'vth.learning.lesson_max_rounds' : 'vth.learning.refresher_max_rounds');
    }
}

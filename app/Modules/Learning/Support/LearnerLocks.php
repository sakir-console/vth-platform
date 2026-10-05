<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The locks of every learner write (D-167, spec §7.1–§7.3).
 *
 * Before the transaction, ensureProfile() makes sure the student's
 * `learning_profiles` row exists (a plain read; only when it is missing, an
 * INSERT IGNORE in its own short transaction). Inside the transaction the
 * common prefix W0 runs: the profile row FOR UPDATE as the first statement
 * (a missing row → 409 resource.conflict), the transaction's one instant
 * `$now = max(now, profile.updated_at + 1 µs)` written back to the row,
 * InstituteAuthority::recheck(…, institute.learning.use), and the current
 * enrolment with a shared lock (none → 404). After the profile lock, plain
 * reads of the student's own learner rows are exact: every writer of them
 * holds that lock until it commits. Run and walk inserts first take shared
 * locks on their content parents, in chain order (contentParents()).
 */
final class LearnerLocks
{
    public function __construct(
        private readonly ConcurrentTransaction $transactions,
        private readonly InstituteAuthority $authority,
    ) {}

    /**
     * Runs a learner write: ensureProfile, then W0 and the body inside one
     * ConcurrentTransaction. A body that returns a LearnerRefusal commits
     * and then refuses; a unique-key race after rollback is mapped by
     * LearningIdempotency. The re-checked permission defaults to
     * institute.learning.use; student assessment writers pass
     * institute.assessments.take (D-232).
     *
     * @template T
     *
     * @param  Closure(CarbonImmutable, StudentEnrollment): (T|LearnerRefusal)  $body
     * @return T
     */
    public function write(User $student, string $instituteId, Closure $body, PermissionKey $permission = PermissionKey::InstituteLearningUse): mixed
    {
        $this->ensureProfile($student->id);

        $attempt = fn (): mixed => $this->transactions->run(function () use ($student, $instituteId, $body, $permission): mixed {
            $now = $this->profile($student->id);
            $this->authority->recheck($student, $instituteId, $permission);

            return $body($now, $this->currentEnrollment($student->id, $instituteId));
        });

        try {
            $result = $attempt();
        } catch (UniqueConstraintViolationException $exception) {
            $result = LearningIdempotency::afterUniqueViolation($exception, $attempt);
        }

        return LearnerRefusal::unwrap($result);
    }

    /**
     * Creates the student's profile row when it is missing, outside the
     * writer's transaction. Its only FK is the signed-in user.
     */
    public function ensureProfile(string $studentId): void
    {
        if (DB::table('learning_profiles')->where('student_user_id', $studentId)->exists()) {
            return;
        }

        $stamp = LearnerClock::stamp(LearnerClock::now());

        $this->transactions->run(fn (): int => DB::table('learning_profiles')->insertOrIgnore([
            'student_user_id' => $studentId,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]));
    }

    /**
     * Locks the profile row (the first statement of the transaction) and
     * returns the transaction's instant, written back to the row.
     */
    public function profile(string $studentId): CarbonImmutable
    {
        $profile = DB::table('learning_profiles')->where('student_user_id', $studentId)->lockForUpdate()->first(['updated_at']);

        if ($profile === null) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }

        $now = LearnerClock::after(LearnerClock::now(), LearnerTime::instant($profile->updated_at));
        DB::table('learning_profiles')->where('student_user_id', $studentId)->update(['updated_at' => LearnerClock::stamp($now)]);

        return $now;
    }

    /**
     * The student's current enrolment at the institute, read with a shared
     * lock so an enrolment ended or moved while the writer waited is seen.
     */
    public function currentEnrollment(string $studentId, string $instituteId): StudentEnrollment
    {
        $enrollment = StudentEnrollment::query()
            ->where('current_student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->sharedLock()
            ->first();

        if ($enrollment === null || ! LearnerScope::isUsable($enrollment)) {
            throw new NotFoundHttpException;
        }

        return $enrollment;
    }

    /**
     * Shared locks on the content parents of a new run or walk, in chain
     * order, by primary key; returns the content version's status as it is
     * committed now (null when there is no version).
     */
    public function contentParents(string $curriculumId, string $curriculumVersionId, ?string $contentId = null, ?string $contentVersionId = null): ?string
    {
        DB::table('curricula')->where('id', $curriculumId)->sharedLock()->first(['id']);
        DB::table('curriculum_versions')->where('id', $curriculumVersionId)->sharedLock()->first(['id']);

        if ($contentId !== null) {
            DB::table('contents')->where('id', $contentId)->sharedLock()->first(['id']);
        }

        if ($contentVersionId === null) {
            return null;
        }

        $status = DB::table('content_versions')->where('id', $contentVersionId)->sharedLock()->value('status');

        return $status === null ? null : (string) $status;
    }
}

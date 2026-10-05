<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The locks of every teacher assessment writer (spec §6.3, §6.4, D-221).
 *
 * write() runs the writer's transaction through ConcurrentTransaction and
 * hands a unique-key race to AssessmentIdempotency. Inside it the writers
 * take, in this order:
 *
 * 1. recheck(): InstituteAuthority for `institute.assessments.manage`, then
 *    `institute.assigned_classes.view` (institutes S → feature states S →
 *    own membership S → own grants S; 403 or 403 feature_disabled);
 * 2. (T15) the path enrolment S by primary key;
 * 3. assignment(): the assignment S by primary key, re-checked active, of
 *    this membership, with an active session, section and class subject
 *    and not self-assigned (D-234), else 404;
 * 4. assessment(): the assessment FOR UPDATE by primary key, in the
 *    assignment's section and class subject (and, for T15, `paper`), else
 *    404; then its `version` (409 resource.conflict + version);
 * 5. the content chain, shared and in chain order, last: `curricula` → the
 *    current curriculum version (AnchorMapper::current(…, lock: true)) →
 *    (T8, T9) the items' `contents` → `content_versions`, ascending ids.
 *
 * No teacher writer ever takes a learner lock (D-210).
 */
final class AssessmentLocks
{
    public function __construct(
        private readonly ConcurrentTransaction $transactions,
        private readonly InstituteAuthority $authority,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $body
     * @param  (Closure(): (int|null))|null  $sheetVersion  see AssessmentIdempotency
     * @return T
     */
    public function write(Closure $body, ?Closure $sheetVersion = null): mixed
    {
        $attempt = fn (): mixed => $this->transactions->run($body);

        try {
            return $attempt();
        } catch (UniqueConstraintViolationException $exception) {
            return AssessmentIdempotency::afterUniqueViolation($exception, $attempt, $sheetVersion);
        }
    }

    public function recheck(User $actor, string $instituteId): InstituteMembership
    {
        $this->authority->recheck($actor, $instituteId, PermissionKey::InstituteAssessmentsManage);

        return $this->authority->recheck($actor, $instituteId, PermissionKey::InstituteAssignedClassesView);
    }

    public function assignment(InstituteMembership $membership, string $assignmentId): InstructorAssignment
    {
        $assignment = InstructorAssignment::query()->whereKey(strtolower($assignmentId))->sharedLock()->first();

        if ($assignment === null
            || $assignment->institute_id !== $membership->institute_id
            || $assignment->membership_id !== $membership->id
            || $assignment->status !== InstructorAssignmentStatus::Active) {
            throw new NotFoundHttpException;
        }

        $assignment->load(['session', 'section', 'sessionClass.level', 'classSubject.subject']);

        if ($assignment->session?->status !== AcademicSessionStatus::Active
            || $assignment->section?->status !== AcademicRecordStatus::Active
            || $assignment->classSubject?->status !== AcademicRecordStatus::Active
            || TeachingScope::selfAssigned($assignment, $membership)) {
            throw new NotFoundHttpException;
        }

        return $assignment;
    }

    public function assessment(InstructorAssignment $assignment, string $assessmentId, bool $paperOnly = false): Assessment
    {
        $assessment = Assessment::query()->whereKey(strtolower($assessmentId))->lockForUpdate()->first();

        if ($assessment === null
            || $assessment->institute_id !== $assignment->institute_id
            || $assessment->class_section_id !== $assignment->class_section_id
            || $assessment->class_subject_id !== $assignment->class_subject_id
            || ($paperOnly && $assessment->delivery->value !== 'paper')) {
            throw new NotFoundHttpException;
        }

        return $assessment;
    }

    public static function version(Assessment $assessment, int $version): void
    {
        if ($assessment->version !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $assessment->version]);
        }
    }

    /**
     * Today must be on or after `opens_on` (T10, T15): 409
     * assessment.not_open with the phase and the window otherwise.
     */
    public static function opened(Assessment $assessment, string $today): void
    {
        $opensOn = $assessment->opens_on?->toDateString();

        if (! AssessmentPhase::hasOpened($opensOn, $today)) {
            throw new RefusedRequest(ApiErrorCode::AssessmentNotOpen, 409, [
                'phase' => AssessmentPhase::of($assessment->status->value, $opensOn, $assessment->closes_on?->toDateString(), $today)->value,
                'opens_on' => $opensOn,
                'closes_on' => $assessment->closes_on?->toDateString(),
            ]);
        }
    }

    /**
     * (T15) The path enrolment, locked shared by primary key before the
     * assignment (the chain order): it must be active, else 404. The
     * caller compares its section with the assignment's.
     */
    public function enrollment(string $enrollmentId): StudentEnrollment
    {
        $enrollment = StudentEnrollment::query()->whereKey(strtolower($enrollmentId))->sharedLock()->first();

        if ($enrollment === null || $enrollment->status !== EnrollmentStatus::Active) {
            throw new NotFoundHttpException;
        }

        return $enrollment;
    }

    public static function status(Assessment $assessment, string ...$allowed): void
    {
        if (! in_array($assessment->status->value, $allowed, true)) {
            throw new RefusedRequest(ApiErrorCode::AssessmentInvalidTransition, 409, ['status' => $assessment->status->value]);
        }
    }

    /**
     * `curricula` S by primary key, then the curriculum's current published
     * version with a locking read (the latest committed one).
     */
    public function curriculumParents(string $curriculumId): ?CurriculumVersion
    {
        DB::table('curricula')->where('id', $curriculumId)->sharedLock()->first(['id']);

        return AnchorMapper::current($curriculumId, lock: true);
    }

    /**
     * Shared locks on the items' contents, then their content versions,
     * each by ascending id; returns the versions' latest committed statuses.
     *
     * @param  list<string>  $contentIds
     * @param  list<string>  $versionIds
     * @return array<string, string> version id => status
     */
    public function contents(array $contentIds, array $versionIds): array
    {
        $contentIds = array_values(array_unique($contentIds));
        $versionIds = array_values(array_unique($versionIds));
        sort($contentIds);
        sort($versionIds);

        if ($contentIds !== []) {
            DB::table('contents')->whereIn('id', $contentIds)->orderBy('id')->sharedLock()->get(['id']);
        }

        if ($versionIds === []) {
            return [];
        }

        return DB::table('content_versions')->whereIn('id', $versionIds)->orderBy('id')->sharedLock()->pluck('status', 'id')
            ->map(fn (mixed $status): string => (string) $status)
            ->all();
    }
}

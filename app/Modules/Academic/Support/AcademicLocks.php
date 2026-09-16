<?php

namespace App\Modules\Academic\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Row locks for academic writers, always taken in the documented order:
 *
 * institutes → institute_feature_states → academic_sessions →
 * session_classes → class_sections → class_subjects → institute_memberships
 * (ascending id) → membership_permission_grants → student_enrollments →
 * instructor_assignments.
 *
 * Structure, enrollment and assignment writes hold the institute and session
 * shared; activation and closure hold both exclusively, so they never
 * interleave with those writes. Records of other institutes answer 404.
 */
final class AcademicLocks
{
    public function __construct(private readonly InstituteFeatures $features) {}

    public function session(string $instituteId, string $sessionId, bool $sessionForUpdate = false, bool $instituteForUpdate = false): AcademicSession
    {
        $institute = Institute::query()->whereKey($instituteId);
        ($instituteForUpdate ? $institute->lockForUpdate() : $institute->sharedLock())->firstOrFail();
        $this->features->enabled($instituteId, lock: true);

        return self::lock(AcademicSession::query()->where('institute_id', $instituteId)->whereKey($sessionId), $sessionForUpdate)
            ?? throw new NotFoundHttpException;
    }

    /**
     * The session, locked shared (or for update), refusing a closed one.
     */
    public function writableSession(string $instituteId, string $sessionId, bool $sessionForUpdate = false): AcademicSession
    {
        $session = $this->session($instituteId, $sessionId, $sessionForUpdate);
        self::assertOpen($session);

        return $session;
    }

    public function sessionClass(AcademicSession $session, string $classId, bool $forUpdate = false): SessionClass
    {
        return self::lock(SessionClass::query()->where('academic_session_id', $session->id)->whereKey($classId), $forUpdate)
            ?? throw new NotFoundHttpException;
    }

    public function section(AcademicSession $session, string $sectionId, bool $forUpdate = false): ClassSection
    {
        return self::lock(ClassSection::query()->where('academic_session_id', $session->id)->whereKey($sectionId), $forUpdate)
            ?? throw new NotFoundHttpException;
    }

    public function classSubject(AcademicSession $session, string $classSubjectId, bool $forUpdate = false): ClassSubject
    {
        return self::lock(ClassSubject::query()->where('academic_session_id', $session->id)->whereKey($classSubjectId), $forUpdate)
            ?? throw new NotFoundHttpException;
    }

    /**
     * Memberships of the institute, locked shared in ascending id order. The
     * acting user's own membership must be included before InstituteAuthority
     * re-checks it, so no membership lock is taken out of order.
     *
     * @param  list<string>  $ids
     * @return Collection<string, InstituteMembership>
     */
    public function memberships(string $instituteId, array $ids): Collection
    {
        return InstituteMembership::query()
            ->where('institute_id', $instituteId)
            ->whereIn('id', array_values(array_unique(array_filter($ids))))
            ->orderBy('id')
            ->sharedLock()
            ->with('roles')
            ->get()
            ->keyBy('id');
    }

    public static function actorMembershipId(string $instituteId, string $userId): string
    {
        return (string) InstituteMembership::query()->where('institute_id', $instituteId)->where('user_id', $userId)->value('id');
    }

    /**
     * A record of the institute read without a lock, to learn its session
     * before taking locks in order; 404 for other institutes.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel
     */
    public static function find(string $model, string $instituteId, string $id): Model
    {
        return $model::query()->where('institute_id', $instituteId)->whereKey($id)->first() ?? throw new NotFoundHttpException;
    }

    public static function assertOpen(AcademicSession $session): void
    {
        if ($session->status === AcademicSessionStatus::Closed) {
            throw new RefusedRequest(ApiErrorCode::AcademicSessionClosed, 409);
        }
    }

    public static function assertActive(SessionClass|ClassSection|ClassSubject $record): void
    {
        if ($record->status !== AcademicRecordStatus::Active) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureArchived, 422);
        }
    }

    public static function assertVersion(Model $record, int $version): void
    {
        $current = (int) $record->getAttribute('version');

        if ($current !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $current]);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    private static function lock(Builder $query, bool $forUpdate): ?Model
    {
        return ($forUpdate ? $query->lockForUpdate() : $query->sharedLock())->first();
    }
}

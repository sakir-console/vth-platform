<?php

namespace App\Modules\Curriculum\Support;

use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Locks and refusals shared by the curriculum writers, in the documented
 * order (D-141): users → platform_role_assignments (PlatformAuthority,
 * shared) → curricula → curriculum_versions → the version's children.
 * Children are written only under their version's lock, so child-first
 * deletes never deadlock. Refusals follow the precedence of spec §5.3:
 * authority 403, missing 404, ownership 403, status 409, version 409.
 */
final class CurriculumLocks
{
    public function __construct(private readonly PlatformAuthority $authority) {}

    public function recheck(User $actor, PermissionKey ...$anyOf): User
    {
        return $this->authority->recheck($actor, ...$anyOf);
    }

    /**
     * Whether the actor still holds the permission, re-read under the same
     * shared locks as recheck().
     */
    public function holds(User $actor, PermissionKey $permission): bool
    {
        try {
            $this->authority->recheck($actor, $permission);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function curriculum(string $id, bool $forUpdate = true): Curriculum
    {
        $query = Curriculum::query()->whereKey($id);

        return ($forUpdate ? $query->lockForUpdate() : $query->sharedLock())->first() ?? throw new NotFoundHttpException;
    }

    public function version(string $id): CurriculumVersion
    {
        return CurriculumVersion::query()->whereKey($id)->lockForUpdate()->first() ?? throw new NotFoundHttpException;
    }

    /**
     * The curriculum a version belongs to, read without a lock so that the
     * curricula row can be locked before the version.
     */
    public static function curriculumIdOf(string $versionId): string
    {
        return (string) (CurriculumVersion::query()->whereKey($versionId)->value('curriculum_id') ?? throw new NotFoundHttpException);
    }

    public static function assertAuthor(CurriculumVersion $version, User $actor): void
    {
        if ($version->author_user_id !== $actor->id) {
            throw new RefusedRequest(ApiErrorCode::CurriculumVersionAuthorOnly, 403);
        }
    }

    public static function assertNotAuthor(CurriculumVersion $version, User $actor): void
    {
        if ($version->author_user_id === $actor->id) {
            throw new RefusedRequest(ApiErrorCode::CurriculumVersionSelfReviewForbidden, 403);
        }
    }

    public static function assertStatus(CurriculumVersion $version, CurriculumVersionStatus ...$allowed): void
    {
        if (! in_array($version->status, $allowed, true)) {
            throw new RefusedRequest(ApiErrorCode::CurriculumVersionInvalidTransition, 409, ['status' => $version->status->value]);
        }
    }

    public static function assertVersion(CurriculumVersion $version, int $expected): void
    {
        if ($version->version !== $expected) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $version->version]);
        }
    }
}

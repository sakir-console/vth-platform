<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Locks and refusals shared by the content writers, in the documented order
 * (spec §5.12, D-141): users → platform_role_assignments (PlatformAuthority,
 * shared) → curricula → contents → content_versions → content_blocks →
 * content_block_translations → media_assets. Refusals follow the precedence
 * of spec §5.3: authority 403, missing 404, ownership 403, status 409,
 * version 409.
 */
final class ContentLocks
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

    public function curriculum(string $id, bool $forUpdate = false): Curriculum
    {
        $query = Curriculum::query()->whereKey($id);

        return ($forUpdate ? $query->lockForUpdate() : $query->sharedLock())->first() ?? throw new NotFoundHttpException;
    }

    public function content(string $id): Content
    {
        return Content::query()->whereKey($id)->lockForUpdate()->first() ?? throw new NotFoundHttpException;
    }

    public function version(string $id): ContentVersion
    {
        return ContentVersion::query()->whereKey($id)->lockForUpdate()->first() ?? throw new NotFoundHttpException;
    }

    /**
     * Locks the given media rows shared, so they stay as they are while the
     * transaction references them.
     *
     * @param  list<string>  $ids
     * @return Collection<string, MediaAsset>
     */
    public function media(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return MediaAsset::query()->whereKey(array_values(array_unique($ids)))->orderBy('id')->sharedLock()->get()->keyBy('id');
    }

    /**
     * The curriculum and content of a version, read without a lock so that
     * the curricula row can be locked first.
     *
     * @return array{curriculum_id: string, content_id: string}
     */
    public static function ownersOf(string $versionId): array
    {
        $row = ContentVersion::query()->whereKey($versionId)->first(['curriculum_id', 'content_id']) ?? throw new NotFoundHttpException;

        return ['curriculum_id' => $row->curriculum_id, 'content_id' => $row->content_id];
    }

    public static function curriculumIdOfContent(string $contentId): string
    {
        return (string) (Content::query()->whereKey($contentId)->value('curriculum_id') ?? throw new NotFoundHttpException);
    }

    public static function assertAuthor(ContentVersion $version, User $actor): void
    {
        if ($version->author_user_id !== $actor->id) {
            throw new RefusedRequest(ApiErrorCode::ContentVersionAuthorOnly, 403);
        }
    }

    public static function assertNotAuthor(ContentVersion $version, User $actor): void
    {
        if ($version->author_user_id === $actor->id) {
            throw new RefusedRequest(ApiErrorCode::ContentVersionSelfReviewForbidden, 403);
        }
    }

    public static function assertStatus(ContentVersion $version, ContentVersionStatus ...$allowed): void
    {
        if (! in_array($version->status, $allowed, true)) {
            throw new RefusedRequest(ApiErrorCode::ContentVersionInvalidTransition, 409, ['status' => $version->status->value]);
        }
    }

    public static function assertVersion(ContentVersion $version, int $expected): void
    {
        if ($version->version !== $expected) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $version->version]);
        }
    }
}

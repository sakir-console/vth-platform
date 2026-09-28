<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentDocumentHash;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\Content\Support\ContentProblems;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;

/**
 * The author submits a complete draft for review (draft → in_review). The
 * problems include `curriculum_outdated`, so a draft pinned to an older
 * curriculum version must be saved once first. The canonical hash is stored
 * and the version is frozen: publish recomputes it and refuses any change.
 */
final class SubmitContentVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion): ContentVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): ContentVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentAuthor);
            $this->locks->curriculum(ContentLocks::ownersOf($versionId)['curriculum_id']);
            $version = $this->locks->version($versionId);
            ContentLocks::assertAuthor($version, $actor);
            ContentLocks::assertStatus($version, ContentVersionStatus::Draft);
            ContentLocks::assertVersion($version, $expectedVersion);

            $snapshot = ContentSnapshot::load($version);
            $this->locks->media(ContentSnapshot::mediaIds($snapshot));
            $problems = ContentProblems::forVersion($version, $snapshot, lockCurrent: true);

            if ($problems['problem_count'] > 0) {
                throw new RefusedRequest(ApiErrorCode::ContentVersionIncomplete, 422, $problems);
            }

            $sha256 = ContentDocumentHash::forVersion($version, $snapshot);
            $version->forceFill([
                'status' => ContentVersionStatus::InReview,
                'submitted_at' => now(),
                'document_sha256' => $sha256,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, ContentVersionEventType::Submitted, $actor, ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value);
            $this->journal->transition('submitted', $actor, $version, ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value, $sha256);

            return $version;
        }));
    }
}

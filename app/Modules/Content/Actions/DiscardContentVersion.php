<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Validation\ValidationException;

/**
 * Discards a lesson draft or a version in review (spec §5.1 "Discard",
 * which applies to content as well). The author may discard their own draft
 * without a reason; a reviewer may discard any draft or version in review,
 * always with a reason. Whether a reason is required depends on the stored
 * author and status, so it is decided here, never by the Form Request.
 */
final class DiscardContentVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion, ?string $reason): ContentVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): ContentVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $reason): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentAuthor, PermissionKey::PlatformContentReview);
            $version = $this->locks->version($versionId);
            $isAuthor = $version->author_user_id === $actor->id;
            $ownerPath = $isAuthor
                && $version->status === ContentVersionStatus::Draft
                && $this->locks->holds($actor, PermissionKey::PlatformContentAuthor);

            if (! $ownerPath) {
                if (! $this->locks->holds($actor, PermissionKey::PlatformContentReview)) {
                    ContentLocks::assertAuthor($version, $actor);
                    ContentLocks::assertStatus($version, ContentVersionStatus::Draft);
                }

                ContentLocks::assertStatus($version, ContentVersionStatus::Draft, ContentVersionStatus::InReview);
            }

            ContentLocks::assertVersion($version, $expectedVersion);
            $reason = PlainText::cleanOrNull($reason);

            if (! $ownerPath && $reason === null) {
                throw ValidationException::withMessages(['reason' => [BlockSchema::message('required', 'reason')]]);
            }

            $from = $version->status->value;
            $version->forceFill([
                'status' => ContentVersionStatus::Discarded,
                'discarded_at' => now(),
                'discarded_by_user_id' => $actor->id,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, ContentVersionEventType::Discarded, $actor, $from, ContentVersionStatus::Discarded->value, $reason);
            $this->journal->transition('discarded', $actor, $version, $from, ContentVersionStatus::Discarded->value);

            return $version;
        }));
    }
}

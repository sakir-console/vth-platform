<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;

/**
 * Emergency takedown of a published lesson (published → withdrawn, spec
 * §5.2). Any reviewer may withdraw, including the version's own author:
 * withdrawal needs no second person. The lesson disappears from every
 * library at once; the reason is kept in the version's history.
 */
final class WithdrawContentVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion, string $reason): ContentVersion
    {
        return $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $reason): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentReview);
            $this->locks->content(ContentLocks::ownersOf($versionId)['content_id']);
            $version = $this->locks->version($versionId);
            ContentLocks::assertStatus($version, ContentVersionStatus::Published);
            ContentLocks::assertVersion($version, $expectedVersion);

            $version->forceFill([
                'status' => ContentVersionStatus::Withdrawn,
                'withdrawn_at' => now(),
                'withdrawn_by_user_id' => $actor->id,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, ContentVersionEventType::Withdrawn, $actor, ContentVersionStatus::Published->value, ContentVersionStatus::Withdrawn->value, PlainText::clean($reason));
            $this->journal->transition('withdrawn', $actor, $version, ContentVersionStatus::Published->value, ContentVersionStatus::Withdrawn->value);

            return $version;
        });
    }
}

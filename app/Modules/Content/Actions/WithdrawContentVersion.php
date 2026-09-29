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
 *
 * Phase 4 (D-159, D-173): a superseded version can be withdrawn too, so
 * staff can stop a faulty old version that open learner runs still use.
 * Its `superseded_at` is cleared (the CHECK ties it to that status); the
 * `superseded` event stays in the history, and the new event records the
 * prior status as `from_status`. Placement is unaffected, because only
 * published versions are placed.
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
            ContentLocks::assertStatus($version, ContentVersionStatus::Published, ContentVersionStatus::Superseded);
            ContentLocks::assertVersion($version, $expectedVersion);

            $from = $version->status->value;
            $version->forceFill([
                'status' => ContentVersionStatus::Withdrawn,
                'withdrawn_at' => now(),
                'withdrawn_by_user_id' => $actor->id,
                ...($version->status === ContentVersionStatus::Superseded ? ['superseded_at' => null] : []),
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, ContentVersionEventType::Withdrawn, $actor, $from, ContentVersionStatus::Withdrawn->value, PlainText::clean($reason));
            $this->journal->transition('withdrawn', $actor, $version, $from, ContentVersionStatus::Withdrawn->value);

            return $version;
        });
    }
}

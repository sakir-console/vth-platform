<?php

namespace App\Modules\Curriculum\Actions;

use App\Modules\Curriculum\Enums\CurriculumVersionEventType;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumJournal;
use App\Modules\Curriculum\Support\CurriculumLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Validation\ValidationException;

/**
 * Discards a draft or a version in review (spec §5.1 "Discard"). The author
 * may discard their own draft without a reason; a reviewer may discard any
 * draft or version in review, always with a reason. Whether a reason is
 * required depends on the stored author and status, so it is decided here,
 * never by the Form Request.
 */
final class DiscardCurriculumVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly CurriculumJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion, ?string $reason): CurriculumVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): CurriculumVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $reason): CurriculumVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformCurriculumAuthor, PermissionKey::PlatformCurriculumReview);
            $version = $this->locks->version($versionId);
            $isAuthor = $version->author_user_id === $actor->id;
            $ownerPath = $isAuthor
                && $version->status === CurriculumVersionStatus::Draft
                && $this->locks->holds($actor, PermissionKey::PlatformCurriculumAuthor);

            if (! $ownerPath) {
                if (! $this->locks->holds($actor, PermissionKey::PlatformCurriculumReview)) {
                    CurriculumLocks::assertAuthor($version, $actor);
                    CurriculumLocks::assertStatus($version, CurriculumVersionStatus::Draft);
                }

                CurriculumLocks::assertStatus($version, CurriculumVersionStatus::Draft, CurriculumVersionStatus::InReview);
            }

            CurriculumLocks::assertVersion($version, $expectedVersion);
            $reason = PlainText::cleanOrNull($reason);

            if (! $ownerPath && $reason === null) {
                throw ValidationException::withMessages(['reason' => [(string) __('validation.required', ['attribute' => __('curriculum.fields.reason')])]]);
            }

            $from = $version->status->value;
            $version->forceFill([
                'status' => CurriculumVersionStatus::Discarded,
                'discarded_at' => now(),
                'discarded_by_user_id' => $actor->id,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, CurriculumVersionEventType::Discarded, $actor, $from, CurriculumVersionStatus::Discarded->value, $reason);
            $this->journal->transition('discarded', $actor, $version, $from, CurriculumVersionStatus::Discarded->value);

            return $version;
        }));
    }
}

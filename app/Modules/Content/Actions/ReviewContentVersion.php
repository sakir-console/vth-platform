<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Media\StoredLottieCheck;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\AnchorMapper;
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
use App\Support\Text\PlainText;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A reviewer's decision on a lesson version in review (spec §5.2): request
 * changes (back to draft, the hash cleared) or publish. Nobody reviews a
 * version they wrote (four-eyes, also enforced by the database). Publishing
 * locks curricula (shared) → contents → the target and the current
 * published version → the referenced media (shared); then the pin must be
 * the current curriculum version, the frozen hash must match and the
 * problems are re-run. The previous published version is superseded before
 * the target is published.
 *
 * Phase 4 (spec §5.9): after the media lock, the stored bytes of every
 * Lottie the version's slides reference must pass the current validator
 * (StoredLottieCheck, resolved lazily and only when one is referenced).
 */
final class ReviewContentVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
    ) {}

    public function requestChanges(User $actor, string $versionId, int $expectedVersion, string $message): ContentVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): ContentVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $message): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentReview);
            $version = $this->locks->version($versionId);
            ContentLocks::assertNotAuthor($version, $actor);
            ContentLocks::assertStatus($version, ContentVersionStatus::InReview);
            ContentLocks::assertVersion($version, $expectedVersion);

            $version->forceFill([
                'status' => ContentVersionStatus::Draft,
                'submitted_at' => null,
                'document_sha256' => null,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, ContentVersionEventType::ChangesRequested, $actor, ContentVersionStatus::InReview->value, ContentVersionStatus::Draft->value, PlainText::clean($message));
            $this->journal->transition('changes_requested', $actor, $version, ContentVersionStatus::InReview->value, ContentVersionStatus::Draft->value);

            return $version;
        }));
    }

    public function publish(User $actor, string $versionId, int $expectedVersion): ContentVersion
    {
        try {
            return $this->journal->guarded($actor, $versionId, fn (): ContentVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion): ContentVersion {
                $this->locks->recheck($actor, PermissionKey::PlatformContentReview);
                $owners = ContentLocks::ownersOf($versionId);
                $this->locks->curriculum($owners['curriculum_id']);
                $this->locks->content($owners['content_id']);
                $version = $this->locks->version($versionId);
                $previous = ContentVersion::query()->where('content_id', $version->content_id)
                    ->where('status', ContentVersionStatus::Published)
                    ->lockForUpdate()
                    ->first();

                ContentLocks::assertNotAuthor($version, $actor);
                ContentLocks::assertStatus($version, ContentVersionStatus::InReview);
                ContentLocks::assertVersion($version, $expectedVersion);

                $snapshot = ContentSnapshot::load($version);
                $media = $this->locks->media(ContentSnapshot::mediaIds($snapshot));
                $lottie = self::lottieReferences($snapshot, $media->filter(fn ($asset): bool => $asset->kind === MediaKind::Lottie)->keys()->all());

                if ($lottie !== []) {
                    app(StoredLottieCheck::class)->assert($lottie);
                }

                $current = AnchorMapper::current($version->curriculum_id, lock: true);

                if ($current === null || $current->id !== $version->curriculum_version_id) {
                    throw new RefusedRequest(ApiErrorCode::ContentVersionCurriculumOutdated, 409, ['current_curriculum_version_id' => $current?->id]);
                }

                $sha256 = ContentDocumentHash::forVersion($version, $snapshot);

                if (! hash_equals((string) $version->document_sha256, $sha256)) {
                    throw new RefusedRequest(ApiErrorCode::ContentVersionDocumentChanged, 409);
                }

                $problems = ContentProblems::forVersion($version, $snapshot, lockCurrent: true);

                if ($problems['problem_count'] > 0) {
                    throw new RefusedRequest(ApiErrorCode::ContentVersionIncomplete, 422, $problems);
                }

                if ($previous !== null) {
                    $previous->forceFill([
                        'status' => ContentVersionStatus::Superseded,
                        'superseded_at' => now(),
                        'version' => $previous->version + 1,
                    ])->save();

                    $this->journal->event($previous, ContentVersionEventType::Superseded, $actor, ContentVersionStatus::Published->value, ContentVersionStatus::Superseded->value);
                    $this->journal->transition('superseded', $actor, $previous, ContentVersionStatus::Published->value, ContentVersionStatus::Superseded->value);
                }

                $version->forceFill([
                    'status' => ContentVersionStatus::Published,
                    'published_at' => now(),
                    'published_by_user_id' => $actor->id,
                    'version' => $version->version + 1,
                ])->save();

                $this->journal->event($version, ContentVersionEventType::Published, $actor, ContentVersionStatus::InReview->value, ContentVersionStatus::Published->value);
                $this->journal->transition('published', $actor, $version, ContentVersionStatus::InReview->value, ContentVersionStatus::Published->value, $sha256);

                return $version;
            }));
        } catch (UniqueConstraintViolationException) {
            $status = ContentVersion::query()->whereKey($versionId)->value('status');

            throw new RefusedRequest(ApiErrorCode::ContentVersionInvalidTransition, 409, ['status' => $status instanceof ContentVersionStatus ? $status->value : (string) $status]);
        }
    }

    /**
     * The Lottie media of the snapshot's slides, each with the path of the
     * slide field that names it.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  list<string>  $lottieIds
     * @return list<array{id: string, field: string}>
     */
    private static function lottieReferences(array $snapshot, array $lottieIds): array
    {
        if ($lottieIds === []) {
            return [];
        }

        $lottie = array_flip($lottieIds);
        $references = [];

        foreach (Variant::values() as $variant) {
            foreach (array_values($snapshot['slides'][$variant] ?? []) as $index => $slide) {
                foreach (['bn', 'en'] as $locale) {
                    $id = $slide['translations'][$locale]['visual_media_id'] ?? null;

                    if ($id !== null && isset($lottie[$id])) {
                        $references[] = ['id' => $id, 'field' => "slides.{$variant}.{$index}.translations.{$locale}.visual_media_id"];
                    }
                }
            }
        }

        return $references;
    }
}

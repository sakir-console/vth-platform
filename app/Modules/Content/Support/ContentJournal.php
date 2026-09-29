<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\ContentVersionEvent;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;

/**
 * The history and audit trail of lessons (spec §8). Version events carry
 * review messages and reasons for content staff; the audit log carries
 * identifiers only. Ownership refusals are audited after their transaction
 * has rolled back.
 */
final class ContentJournal
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function event(ContentVersion $version, ContentVersionEventType $event, User $actor, ?string $from, ?string $to, ?string $message = null): void
    {
        $row = new ContentVersionEvent;
        $row->forceFill([
            'content_version_id' => $version->id,
            'version_author_user_id' => $version->author_user_id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'actor_user_id' => $actor->id,
            'message' => $message,
            'occurred_at' => now(),
        ])->save();
    }

    public function contentCreated(User $actor, Content $content, ?string $topicId): void
    {
        $this->audit->record('content.created', $actor, 'content', $content->id, [
            'content_id' => $content->id,
            'curriculum_id' => $content->curriculum_id,
            'kind' => $content->kind->value,
            'topic_id' => $topicId,
        ]);
    }

    public function versionCreated(User $actor, ContentVersion $version): void
    {
        $this->audit->record('content_version.created', $actor, 'content_version', $version->id, [
            'content_id' => $version->content_id,
            'content_version_id' => $version->id,
            'curriculum_version_id' => $version->curriculum_version_id,
            'version' => $version->version,
        ]);
    }

    /**
     * @param  list<string>  $locales  the languages the saved lesson has text in
     * @param  int  $questionCount  check questions of the version after the save (D-174)
     * @param  int  $slideCount  pre-made slides of the version after the save (D-174)
     */
    public function saved(User $actor, ContentVersion $version, int $blockCount, array $locales, int $questionCount = 0, int $slideCount = 0): void
    {
        $this->audit->record('content_version.saved', $actor, 'content_version', $version->id, [
            'content_id' => $version->content_id,
            'content_version_id' => $version->id,
            'curriculum_version_id' => $version->curriculum_version_id,
            'topic_id' => $version->curriculum_topic_id,
            'version' => $version->version,
            'block_count' => $blockCount,
            'locales' => $locales,
            'question_count' => $questionCount,
            'slide_count' => $slideCount,
        ]);
    }

    /**
     * Audits a status change (submitted, changes_requested, published,
     * superseded, withdrawn, discarded).
     */
    public function transition(string $event, User $actor, ContentVersion $version, string $from, string $to, ?string $sha256 = null): void
    {
        $this->audit->record('content_version.'.$event, $actor, 'content_version', $version->id, [
            'content_id' => $version->content_id,
            'content_version_id' => $version->id,
            'version' => $version->version,
            'from_status' => $from,
            'to_status' => $to,
            ...($sha256 !== null ? ['sha256' => $sha256] : []),
        ]);
    }

    /**
     * Runs a write; an ownership refusal (author only, self review) is
     * audited after the transaction has rolled back, then re-thrown.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    public function guarded(User $actor, string $versionId, callable $write): mixed
    {
        try {
            return $write();
        } catch (RefusedRequest $refusal) {
            $reason = match ($refusal->errorCode()) {
                ApiErrorCode::ContentVersionAuthorOnly => 'author_only',
                ApiErrorCode::ContentVersionSelfReviewForbidden => 'self_review_forbidden',
                default => null,
            };

            if ($reason !== null) {
                $this->audit->record('content_version.refused', $actor, 'content_version', $versionId, [
                    'content_version_id' => $versionId,
                    'reason_code' => $reason,
                ]);
            }

            throw $refusal;
        }
    }
}

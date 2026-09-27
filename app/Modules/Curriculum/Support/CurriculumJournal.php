<?php

namespace App\Modules\Curriculum\Support;

use App\Modules\Curriculum\Enums\CurriculumVersionEventType;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\CurriculumVersionEvent;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;

/**
 * The history and audit trail of curriculum versions (spec §8). Version
 * events carry review messages and reasons for content staff; the audit log
 * carries identifiers only. Ownership refusals are audited after their
 * transaction has rolled back.
 */
final class CurriculumJournal
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function event(CurriculumVersion $version, CurriculumVersionEventType $event, User $actor, ?string $from, ?string $to, ?string $message = null): void
    {
        $row = new CurriculumVersionEvent;
        $row->forceFill([
            'curriculum_version_id' => $version->id,
            'version_author_user_id' => $version->author_user_id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'actor_user_id' => $actor->id,
            'message' => $message,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * Audits a status change of a version (submitted, changes_requested,
     * published, superseded, discarded).
     */
    public function transition(string $event, User $actor, CurriculumVersion $version, string $from, string $to, ?string $sha256 = null): void
    {
        $this->audit->record('curriculum_version.'.$event, $actor, 'curriculum_version', $version->id, [
            'curriculum_id' => $version->curriculum_id,
            'curriculum_version_id' => $version->id,
            'version' => $version->version,
            'from_status' => $from,
            'to_status' => $to,
            ...($sha256 !== null ? ['sha256' => $sha256] : []),
        ]);
    }

    /**
     * Audits a version created or saved.
     */
    public function written(string $event, User $actor, CurriculumVersion $version): void
    {
        $this->audit->record('curriculum_version.'.$event, $actor, 'curriculum_version', $version->id, [
            'curriculum_id' => $version->curriculum_id,
            'curriculum_version_id' => $version->id,
            'version' => $version->version,
        ]);
    }

    public function conceptCreated(User $actor, string $conceptId, string $subjectId, string $versionId): void
    {
        $this->audit->record('learning_concept.created', $actor, 'learning_concept', $conceptId, [
            'concept_id' => $conceptId,
            'subject_id' => $subjectId,
            'curriculum_version_id' => $versionId,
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
                ApiErrorCode::CurriculumVersionAuthorOnly => 'author_only',
                ApiErrorCode::CurriculumVersionSelfReviewForbidden => 'self_review_forbidden',
                default => null,
            };

            if ($reason !== null) {
                $this->audit->record('curriculum_version.refused', $actor, 'curriculum_version', $versionId, [
                    'curriculum_version_id' => $versionId,
                    'reason_code' => $reason,
                ]);
            }

            throw $refusal;
        }
    }
}

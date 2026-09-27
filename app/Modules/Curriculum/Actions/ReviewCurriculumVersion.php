<?php

namespace App\Modules\Curriculum\Actions;

use App\Modules\Curriculum\Enums\CurriculumVersionEventType;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumDocumentHash;
use App\Modules\Curriculum\Support\CurriculumJournal;
use App\Modules\Curriculum\Support\CurriculumLocks;
use App\Modules\Curriculum\Support\CurriculumOutline;
use App\Modules\Curriculum\Support\CurriculumProblems;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A reviewer's decision on a version in review (spec §5.1): request changes
 * (back to draft, the hash cleared) or publish. Nobody reviews a version
 * they wrote (four-eyes, also enforced by the database). Publishing locks
 * the curriculum first, recomputes the frozen hash and re-runs the problems;
 * the previous current version is superseded before the target is
 * published.
 */
final class ReviewCurriculumVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly CurriculumJournal $journal,
    ) {}

    public function requestChanges(User $actor, string $versionId, int $expectedVersion, string $message): CurriculumVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): CurriculumVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $message): CurriculumVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformCurriculumReview);
            $version = $this->locks->version($versionId);
            CurriculumLocks::assertNotAuthor($version, $actor);
            CurriculumLocks::assertStatus($version, CurriculumVersionStatus::InReview);
            CurriculumLocks::assertVersion($version, $expectedVersion);

            $version->forceFill([
                'status' => CurriculumVersionStatus::Draft,
                'submitted_at' => null,
                'document_sha256' => null,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, CurriculumVersionEventType::ChangesRequested, $actor, CurriculumVersionStatus::InReview->value, CurriculumVersionStatus::Draft->value, PlainText::clean($message));
            $this->journal->transition('changes_requested', $actor, $version, CurriculumVersionStatus::InReview->value, CurriculumVersionStatus::Draft->value);

            return $version;
        }));
    }

    public function publish(User $actor, string $versionId, int $expectedVersion): CurriculumVersion
    {
        try {
            return $this->journal->guarded($actor, $versionId, fn (): CurriculumVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion): CurriculumVersion {
                $this->locks->recheck($actor, PermissionKey::PlatformCurriculumReview);
                $curriculum = $this->locks->curriculum(CurriculumLocks::curriculumIdOf($versionId));
                $version = $this->locks->version($versionId);
                $current = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)
                    ->where('status', CurriculumVersionStatus::Published)
                    ->lockForUpdate()
                    ->first();

                CurriculumLocks::assertNotAuthor($version, $actor);
                CurriculumLocks::assertStatus($version, CurriculumVersionStatus::InReview);
                CurriculumLocks::assertVersion($version, $expectedVersion);

                $sha256 = CurriculumDocumentHash::forVersion($version);

                if (! hash_equals((string) $version->document_sha256, $sha256)) {
                    throw new RefusedRequest(ApiErrorCode::CurriculumVersionDocumentChanged, 409);
                }

                $problems = CurriculumProblems::of(CurriculumOutline::load($version), $version->page_count);

                if ($problems['problem_count'] > 0) {
                    throw new RefusedRequest(ApiErrorCode::CurriculumVersionIncomplete, 422, $problems);
                }

                if ($current !== null) {
                    $current->forceFill([
                        'status' => CurriculumVersionStatus::Superseded,
                        'superseded_at' => now(),
                        'version' => $current->version + 1,
                    ])->save();

                    $this->journal->event($current, CurriculumVersionEventType::Superseded, $actor, CurriculumVersionStatus::Published->value, CurriculumVersionStatus::Superseded->value);
                    $this->journal->transition('superseded', $actor, $current, CurriculumVersionStatus::Published->value, CurriculumVersionStatus::Superseded->value);
                }

                $version->forceFill([
                    'status' => CurriculumVersionStatus::Published,
                    'published_at' => now(),
                    'published_by_user_id' => $actor->id,
                    'version' => $version->version + 1,
                ])->save();

                $this->journal->event($version, CurriculumVersionEventType::Published, $actor, CurriculumVersionStatus::InReview->value, CurriculumVersionStatus::Published->value);
                $this->journal->transition('published', $actor, $version, CurriculumVersionStatus::InReview->value, CurriculumVersionStatus::Published->value, $sha256);

                return $version;
            }));
        } catch (UniqueConstraintViolationException) {
            $status = CurriculumVersion::query()->whereKey($versionId)->value('status');

            throw new RefusedRequest(ApiErrorCode::CurriculumVersionInvalidTransition, 409, ['status' => $status instanceof CurriculumVersionStatus ? $status->value : (string) $status]);
        }
    }
}

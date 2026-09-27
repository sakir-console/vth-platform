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

/**
 * The author submits a complete draft for review (draft → in_review). The
 * document's canonical hash is stored and the version is frozen: publish
 * recomputes the hash and refuses any change.
 */
final class SubmitCurriculumVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly CurriculumJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion): CurriculumVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): CurriculumVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion): CurriculumVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformCurriculumAuthor);
            $version = $this->locks->version($versionId);
            CurriculumLocks::assertAuthor($version, $actor);
            CurriculumLocks::assertStatus($version, CurriculumVersionStatus::Draft);
            CurriculumLocks::assertVersion($version, $expectedVersion);

            $problems = CurriculumProblems::of(CurriculumOutline::load($version), $version->page_count);

            if ($problems['problem_count'] > 0) {
                throw new RefusedRequest(ApiErrorCode::CurriculumVersionIncomplete, 422, $problems);
            }

            $sha256 = CurriculumDocumentHash::forVersion($version);
            $version->forceFill([
                'status' => CurriculumVersionStatus::InReview,
                'submitted_at' => now(),
                'document_sha256' => $sha256,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->event($version, CurriculumVersionEventType::Submitted, $actor, CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value);
            $this->journal->transition('submitted', $actor, $version, CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value, $sha256);

            return $version;
        }));
    }
}

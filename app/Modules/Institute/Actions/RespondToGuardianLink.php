<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Support\GuardianLinks;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A guardian's own actions on their links: withdraw an unresolved request,
 * accept or decline an institute invitation, and revoke a verified link.
 * Declined, withdrawn and revoked links are kept. Revoking never changes the
 * child's account or membership. While the institute's guardian-link
 * feature is disabled only acceptance is refused; withdrawing, declining and
 * revoking one's own link stay available.
 */
final class RespondToGuardianLink
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly GuardianLinks $links,
        private readonly AssignAccountRole $roles,
        private readonly AuditRecorder $audit,
        private readonly InstituteFeatures $features,
    ) {}

    public function withdraw(User $guardian, string $linkId, int $version): GuardianStudentLink
    {
        return $this->transaction->run(function () use ($guardian, $linkId, $version): GuardianStudentLink {
            StudentGuardianGuard::lockUsers($guardian->id);
            $link = StudentGuardianGuard::lockLinkForGuardian($linkId, $guardian);
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::PendingVerification && $link->origin === GuardianLinkOrigin::GuardianRequest);
            StudentGuardianGuard::requireLinkVersion($link, $version);

            $this->close($link, GuardianLinkStatus::Withdrawn, $guardian);
            $this->audit->record('guardian_link.withdrawn', $guardian, 'guardian_link', $link->id, [], $link->institute_id);

            return $link;
        });
    }

    public function decline(User $guardian, string $linkId, int $version): GuardianStudentLink
    {
        return $this->transaction->run(function () use ($guardian, $linkId, $version): GuardianStudentLink {
            StudentGuardianGuard::lockUsers($guardian->id);
            $link = StudentGuardianGuard::lockLinkForGuardian($linkId, $guardian);
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::PendingGuardianAcceptance);
            StudentGuardianGuard::requireLinkVersion($link, $version);

            $this->close($link, GuardianLinkStatus::Declined, $guardian);
            $this->audit->record('guardian_link.declined', $guardian, 'guardian_link', $link->id, [], $link->institute_id);

            return $link;
        });
    }

    /**
     * Accepting an institute invitation re-checks the institute, the child's
     * membership, both accounts, duplicates and the guardian limit on locked
     * rows.
     */
    public function accept(User $guardian, string $linkId, int $version): GuardianStudentLink
    {
        $studentId = GuardianStudentLink::query()->whereKey($linkId)->where('guardian_user_id', $guardian->id)->firstOrFail(['student_user_id'])->student_user_id;

        try {
            return $this->transaction->run(function () use ($guardian, $linkId, $version, $studentId): GuardianStudentLink {
                $users = StudentGuardianGuard::lockUsers($guardian->id, $studentId);
                $locked = $users->get($guardian->id) ?? throw new RefusedRequest(ApiErrorCode::Conflict, 409);
                $link = StudentGuardianGuard::lockLinkForGuardian($linkId, $guardian);
                StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::PendingGuardianAcceptance);
                StudentGuardianGuard::requireLinkVersion($link, $version);
                $this->features->require($link->institute_id, FeatureKey::GuardianLinks);
                StudentGuardianGuard::refuseStudentAccount($locked);

                $student = $users->get((string) $studentId);

                if ($student === null || StudentGuardianGuard::usableStudentMembership($student, $link->institute_id) === null) {
                    throw new RefusedRequest(ApiErrorCode::GuardianLinkStudentUnavailable, 422);
                }

                $this->links->assertNotLinked($guardian->id, $student->id, $link->id);
                $this->links->assertCapacity($student->id);

                $link->forceFill(['guardian_accepted_at' => now()]);
                $this->links->markVerified($link, $student->id, (string) ($link->verified_by_user_id ?? $link->linked_by_user_id));

                $this->audit->record('guardian_link.accepted', $locked, 'guardian_link', $link->id, ['student_user_id' => $student->id, 'is_primary' => $link->is_primary], $link->institute_id);
                $this->roles->handle($locked, RoleKey::Guardian, null);

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    /**
     * @return array{0: GuardianStudentLink, 1: int} the revoked link and the child's remaining verified guardians
     */
    public function revoke(User $guardian, string $linkId, int $version): array
    {
        $studentId = GuardianStudentLink::query()->whereKey($linkId)->where('guardian_user_id', $guardian->id)->firstOrFail(['student_user_id'])->student_user_id;

        return $this->transaction->run(function () use ($guardian, $linkId, $version, $studentId): array {
            StudentGuardianGuard::lockUsers($guardian->id, $studentId);
            $link = StudentGuardianGuard::lockLinkForGuardian($linkId, $guardian);
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::Verified);
            StudentGuardianGuard::requireLinkVersion($link, $version);

            $wasPrimary = $link->is_primary;
            $link->forceFill([
                'status' => GuardianLinkStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by_user_id' => $guardian->id,
                'version' => $link->version + 1,
            ])->save();

            $promoted = $this->links->promotePrimary((string) $link->student_user_id);

            $this->audit->record('guardian_link.revoked', $guardian, 'guardian_link', $link->id, ['student_user_id' => $link->student_user_id, 'is_primary' => $wasPrimary], $link->institute_id);

            if ($promoted !== null) {
                $this->audit->record('guardian_link.primary_changed', $guardian, 'guardian_link', $promoted->id, ['student_user_id' => $link->student_user_id, 'is_primary' => true], $link->institute_id);
            }

            return [$link, $this->links->verifiedCount((string) $link->student_user_id)];
        });
    }

    private function close(GuardianStudentLink $link, GuardianLinkStatus $status, User $guardian): void
    {
        $link->forceFill([
            'status' => $status,
            'decided_at' => now(),
            'decided_by_user_id' => $guardian->id,
            'version' => $link->version + 1,
        ])->save();
    }
}

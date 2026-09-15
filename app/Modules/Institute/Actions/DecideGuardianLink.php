<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Support\GuardianLinks;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Institute Admin decisions on guardian links of the institute in the path:
 * verify or reject a guardian's request, revoke a verified link or withdraw a
 * pending invitation, and choose the primary guardian. Each decision locks the
 * child's row, re-checks the admin's own permission and refuses the admin's
 * own link. Rejected, withdrawn and revoked links are kept.
 */
final class DecideGuardianLink
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly InstituteAuthority $authority,
        private readonly GuardianLinks $links,
        private readonly AuditRecorder $audit,
    ) {}

    public function verify(User $reviewer, CurrentInstitute $context, string $linkId, int $version): GuardianStudentLink
    {
        $pending = GuardianStudentLink::query()->whereKey($linkId)->where('institute_id', $context->institute->id)->firstOrFail();
        $studentId = $pending->student_user_id ?? ($pending->requested_student_username === null ? null : UserIdentity::query()
            ->where('type', IdentityType::Username)
            ->where('identifier', $pending->requested_student_username)
            ->value('user_id'));

        return $this->run($reviewer, $context, $linkId, $version, [$pending->guardian_user_id, $studentId], function (GuardianStudentLink $link, $users) use ($reviewer, $studentId): void {
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::PendingVerification);

            $guardian = $users->get($link->guardian_user_id);

            if ($guardian === null || ! $guardian->status->canAuthenticate()) {
                throw new RefusedRequest(ApiErrorCode::GuardianAccountIneligible, 422);
            }

            StudentGuardianGuard::refuseStudentAccount($guardian);

            $student = $studentId === null ? null : $users->get($studentId);

            if ($student === null || StudentGuardianGuard::usableStudentMembership($student, $link->institute_id) === null) {
                throw new RefusedRequest(ApiErrorCode::GuardianLinkStudentUnavailable, 422);
            }

            $this->links->assertNotLinked($guardian->id, $student->id, $link->id);
            $this->links->assertCapacity($student->id);
            $this->links->markVerified($link, $student->id, $reviewer->id);

            $this->audit->record('guardian_link.verified', $reviewer, 'guardian_link', $link->id, ['student_user_id' => $student->id, 'is_primary' => $link->is_primary], $link->institute_id);
        });
    }

    public function reject(User $reviewer, CurrentInstitute $context, string $linkId, int $version, string $reason, ?string $internalNote): GuardianStudentLink
    {
        return $this->run($reviewer, $context, $linkId, $version, [], function (GuardianStudentLink $link) use ($reviewer, $reason, $internalNote): void {
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::PendingVerification);

            $link->forceFill([
                'status' => GuardianLinkStatus::Rejected,
                'visible_reason' => $reason,
                'internal_note' => $internalNote,
                'decided_at' => now(),
                'decided_by_user_id' => $reviewer->id,
                'version' => $link->version + 1,
            ])->save();

            $this->audit->record('guardian_link.rejected', $reviewer, 'guardian_link', $link->id, [], $link->institute_id);
        });
    }

    /**
     * Revokes a verified link (the next verified guardian may become primary)
     * or withdraws an invitation that was not accepted yet.
     */
    public function revoke(User $reviewer, CurrentInstitute $context, string $linkId, int $version, string $reason, ?string $internalNote): GuardianStudentLink
    {
        $studentId = GuardianStudentLink::query()->whereKey($linkId)->where('institute_id', $context->institute->id)->firstOrFail(['student_user_id'])->student_user_id;

        return $this->run($reviewer, $context, $linkId, $version, [$studentId], function (GuardianStudentLink $link) use ($reviewer, $reason, $internalNote): void {
            StudentGuardianGuard::requireLinkStatus($link, in_array($link->status, [GuardianLinkStatus::Verified, GuardianLinkStatus::PendingGuardianAcceptance], true));

            if ($link->status === GuardianLinkStatus::PendingGuardianAcceptance) {
                $link->forceFill([
                    'status' => GuardianLinkStatus::Withdrawn,
                    'visible_reason' => $reason,
                    'internal_note' => $internalNote,
                    'decided_at' => now(),
                    'decided_by_user_id' => $reviewer->id,
                    'version' => $link->version + 1,
                ])->save();

                $this->audit->record('guardian_link.invitation_withdrawn', $reviewer, 'guardian_link', $link->id, ['student_user_id' => $link->student_user_id], $link->institute_id);

                return;
            }

            $wasPrimary = $link->is_primary;
            $link->forceFill([
                'status' => GuardianLinkStatus::Revoked,
                'visible_reason' => $reason,
                'internal_note' => $internalNote,
                'revoked_at' => now(),
                'revoked_by_user_id' => $reviewer->id,
                'version' => $link->version + 1,
            ])->save();

            $promoted = $this->links->promotePrimary((string) $link->student_user_id);

            $this->audit->record('guardian_link.revoked', $reviewer, 'guardian_link', $link->id, ['student_user_id' => $link->student_user_id, 'is_primary' => $wasPrimary], $link->institute_id);

            if ($promoted !== null) {
                $this->audit->record('guardian_link.primary_changed', $reviewer, 'guardian_link', $promoted->id, ['student_user_id' => $link->student_user_id, 'is_primary' => true], $link->institute_id);
            }
        });
    }

    public function makePrimary(User $reviewer, CurrentInstitute $context, string $linkId, int $version): GuardianStudentLink
    {
        $studentId = GuardianStudentLink::query()->whereKey($linkId)->where('institute_id', $context->institute->id)->firstOrFail(['student_user_id'])->student_user_id;

        return $this->run($reviewer, $context, $linkId, $version, [$studentId], function (GuardianStudentLink $link) use ($reviewer): void {
            StudentGuardianGuard::requireLinkStatus($link, $link->status === GuardianLinkStatus::Verified);

            if ($link->is_primary) {
                return;
            }

            $this->links->makePrimary($link);
            $this->audit->record('guardian_link.primary_changed', $reviewer, 'guardian_link', $link->id, ['student_user_id' => $link->student_user_id, 'is_primary' => true], $link->institute_id);
        });
    }

    /**
     * @param  list<string|null>  $userIds  users to lock first (guardian, child)
     * @param  callable(GuardianStudentLink, Collection<string, User>): void  $change
     */
    private function run(User $reviewer, CurrentInstitute $context, string $linkId, int $version, array $userIds, callable $change): GuardianStudentLink
    {
        $instituteId = $context->institute->id;

        try {
            return $this->transaction->run(function () use ($reviewer, $instituteId, $linkId, $version, $userIds, $change): GuardianStudentLink {
                $users = StudentGuardianGuard::lockUsers(...$userIds);
                InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
                $link = StudentGuardianGuard::lockLinkForInstitute($linkId, $instituteId);
                $this->authority->recheck($reviewer, $instituteId, PermissionKey::InstituteGuardianLinksDecide);

                if ($link->guardian_user_id === $reviewer->id) {
                    throw new RefusedRequest(ApiErrorCode::GuardianLinkSelfReviewForbidden, 403);
                }

                StudentGuardianGuard::requireLinkVersion($link, $version);
                $change($link, $users);

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }
}

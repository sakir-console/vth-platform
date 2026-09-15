<?php

namespace App\Modules\Institute\Support;

use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

/**
 * Guardian-count, uniqueness and primary-guardian rules. Callers hold the
 * child's users row lock, so these checks and changes cannot interleave for
 * one child; the unique indexes on guardian_student_links are the final guard.
 *
 * Primary guardian: the first guardian verified for a child becomes primary.
 * When the primary guardian's link ends, the earliest verified remaining
 * guardian becomes primary. An Institute Admin may move the primary role to
 * another verified guardian. At most one verified primary exists per child.
 */
final class GuardianLinks
{
    public function maximum(): int
    {
        return (int) config('vth.guardians.max_verified_guardians_per_student');
    }

    public function verifiedCount(string $studentId): int
    {
        return GuardianStudentLink::query()->where('student_user_id', $studentId)->where('status', GuardianLinkStatus::Verified)->lockForUpdate()->count();
    }

    public function assertCapacity(string $studentId): void
    {
        if ($this->verifiedCount($studentId) >= $this->maximum()) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkGuardianLimitReached, 422, ['max_verified_guardians' => $this->maximum()]);
        }
    }

    public function assertNotLinked(string $guardianId, string $studentId, ?string $exceptLinkId = null): void
    {
        $linked = GuardianStudentLink::query()
            ->where('guardian_user_id', $guardianId)
            ->where('student_user_id', $studentId)
            ->whereIn('status', GuardianLinkStatus::live())
            ->when($exceptLinkId !== null, fn ($query) => $query->whereKeyNot($exceptLinkId))
            ->lockForUpdate()
            ->exists();

        if ($linked) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkAlreadyLinked, 422);
        }
    }

    /**
     * Marks the link verified for the student; primary when the child has no
     * verified primary guardian yet.
     */
    public function markVerified(GuardianStudentLink $link, string $studentId, string $verifiedBy): void
    {
        $hasPrimary = GuardianStudentLink::query()
            ->where('student_user_id', $studentId)
            ->where('status', GuardianLinkStatus::Verified)
            ->where('is_primary', true)
            ->lockForUpdate()
            ->exists();

        $link->forceFill([
            'student_user_id' => $studentId,
            'status' => GuardianLinkStatus::Verified,
            'is_primary' => ! $hasPrimary,
            'verified_by_user_id' => $verifiedBy,
            'verified_at' => now(),
            'version' => $link->version + 1,
        ])->save();
    }

    /**
     * After a verified link ended: promotes the earliest verified remaining
     * guardian when the child has no primary guardian.
     */
    public function promotePrimary(string $studentId): ?GuardianStudentLink
    {
        $verified = GuardianStudentLink::query()->where('student_user_id', $studentId)->where('status', GuardianLinkStatus::Verified)->lockForUpdate()->orderBy('verified_at')->orderBy('id')->get();

        if ($verified->isEmpty() || $verified->contains('is_primary', true)) {
            return null;
        }

        $next = $verified->first();
        $next->forceFill(['is_primary' => true, 'version' => $next->version + 1])->save();

        return $next;
    }

    /**
     * Moves the primary role to this verified link.
     */
    public function makePrimary(GuardianStudentLink $link): void
    {
        GuardianStudentLink::query()
            ->where('student_user_id', $link->student_user_id)
            ->where('status', GuardianLinkStatus::Verified)
            ->where('is_primary', true)
            ->whereKeyNot($link->id)
            ->update(['is_primary' => false, 'updated_at' => now()]);

        $link->forceFill(['is_primary' => true, 'version' => $link->version + 1])->save();
    }
}

<?php

namespace App\Modules\Institute\Support;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Support\Collection;

/**
 * Whether an Institute Admin may replace an instructor's temporary password.
 *
 * Only an account this institute created and that nobody else has any claim
 * to: an active account that has never chosen its own password, with exactly
 * one membership (this institute, created by the admin workflow, Instructor
 * role only), exactly one instructor application (the approved admin-created
 * record for that membership), no institute applications and no platform
 * role assignment, current or revoked. Anything else makes ownership
 * ambiguous and is refused. The reissue action evaluates this again on
 * locked rows inside its transaction.
 */
final class InstructorCredentialEligibility
{
    /**
     * Unlocked read, for showing the action. Never sufficient on its own.
     */
    public function reissuable(User $target, string $instituteId): bool
    {
        return $this->allows(
            $target,
            $instituteId,
            InstructorApplication::query()->where('applicant_user_id', $target->id)->get(),
            InstituteMembership::query()->where('user_id', $target->id)->with('roles')->get(),
        );
    }

    /**
     * @param  Collection<int, InstructorApplication>  $applications  every instructor application of the target
     * @param  Collection<int, InstituteMembership>  $memberships  every membership of the target, with roles
     */
    public function allows(User $target, string $instituteId, Collection $applications, Collection $memberships): bool
    {
        if (! $target->status->canAuthenticate() || ! $target->must_change_password || $target->password_changed_at !== null) {
            return false;
        }

        $membership = $memberships->first();

        if ($memberships->count() !== 1
            || $membership->institute_id !== $instituteId
            || $membership->status !== MembershipStatus::Active
            || $membership->source !== MembershipSource::InstituteAdmin->value
            || $membership->roles->pluck('key')->all() !== [RoleKey::Instructor->value]) {
            return false;
        }

        $application = $applications->first();

        if ($applications->count() !== 1
            || $application->origin !== InstructorApplicationOrigin::InstituteAdmin
            || $application->status !== InstructorApplicationStatus::Approved
            || $application->institute_id !== $instituteId
            || $application->membership_id !== $membership->id
            || $application->created_by_user_id !== $membership->created_by_user_id) {
            return false;
        }

        return ! PlatformRoleAssignment::query()->where('user_id', $target->id)->exists()
            && ! InstituteApplication::query()->where('applicant_user_id', $target->id)->exists();
    }
}

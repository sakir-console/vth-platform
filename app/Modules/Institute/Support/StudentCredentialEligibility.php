<?php

namespace App\Modules\Institute\Support;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\AccountRoleAssignment;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Support\Collection;

/**
 * Whether an Institute Admin may replace a student's temporary password.
 *
 * Only an account this institute created and nobody else has a claim to: an
 * active account holding an unused temporary password, with exactly one
 * membership (this institute, admin-created, Student role only) and no other
 * relationship — no instructor, institute or student applications as
 * applicant, no platform or account role (revoked included) and no guardian
 * link as guardian. A multi-role account never qualifies merely because it
 * also has the Student role. Passwordless accounts from an approved guardian
 * application are not reissued here; their guardian sets the first password.
 */
final class StudentCredentialEligibility
{
    public function reissuable(User $target, string $instituteId): bool
    {
        return $this->allows($target, $instituteId, InstituteMembership::query()->where('user_id', $target->id)->with('roles')->get());
    }

    /**
     * @param  Collection<int, InstituteMembership>  $memberships  every membership of the target, with roles
     */
    public function allows(User $target, string $instituteId, Collection $memberships): bool
    {
        if (! $target->status->canAuthenticate() || $target->password === null || ! $target->must_change_password || $target->password_changed_at !== null) {
            return false;
        }

        $membership = $memberships->first();

        if ($memberships->count() !== 1
            || $membership->institute_id !== $instituteId
            || $membership->status !== MembershipStatus::Active
            || $membership->source !== MembershipSource::InstituteAdmin->value
            || $membership->roles->pluck('key')->all() !== [RoleKey::Student->value]) {
            return false;
        }

        return ! InstructorApplication::query()->where('applicant_user_id', $target->id)->exists()
            && ! InstituteApplication::query()->where('applicant_user_id', $target->id)->exists()
            && ! StudentApplication::query()->where('applicant_user_id', $target->id)->exists()
            && ! PlatformRoleAssignment::query()->where('user_id', $target->id)->exists()
            && ! AccountRoleAssignment::query()->where('user_id', $target->id)->exists()
            && ! GuardianStudentLink::query()->where('guardian_user_id', $target->id)->exists();
    }
}

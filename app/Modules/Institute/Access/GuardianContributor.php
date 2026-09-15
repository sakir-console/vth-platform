<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\AccessContribution;
use App\Modules\IdentityAccess\Access\ContributesAccountAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\StudentApplication;

/**
 * Adds the guardian summary to /me: counts only, never child data. Pending
 * invitations are counted for every account so an invited person can find
 * them before holding the Guardian role.
 */
final class GuardianContributor implements ContributesAccountAccess
{
    public function contribute(User $user): AccessContribution
    {
        $applications = StudentApplication::query()->where('applicant_user_id', $user->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as open', array_map(fn (StudentApplicationStatus $status) => $status->value, StudentApplicationStatus::open()))
            ->toBase()
            ->first();

        $links = GuardianStudentLink::query()->where('guardian_user_id', $user->id)->whereIn('status', GuardianLinkStatus::live())->get(['status', 'origin']);
        $open = (int) ($applications->open ?? 0);
        $max = (int) config('vth.guardians.max_open_student_applications');

        return new AccessContribution(attributes: [
            'guardian' => [
                'student_applications' => (int) ($applications->total ?? 0),
                'open_student_applications' => $open,
                'max_open_student_applications' => $max,
                'can_apply' => $open < $max,
                'open_link_requests' => $links->filter(fn (GuardianStudentLink $link) => $link->status === GuardianLinkStatus::PendingVerification && $link->origin === GuardianLinkOrigin::GuardianRequest)->count(),
                'pending_invitations' => $links->where('status', GuardianLinkStatus::PendingGuardianAcceptance)->count(),
                'verified_children' => $links->where('status', GuardianLinkStatus::Verified)->count(),
            ],
        ]);
    }
}

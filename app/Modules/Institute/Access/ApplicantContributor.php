<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\AccessContribution;
use App\Modules\IdentityAccess\Access\ContributesAccountAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;

/**
 * Adds the applicant summary to /me. Applying is available to every active
 * account and grants no institute privileges.
 */
final class ApplicantContributor implements ContributesAccountAccess
{
    public function contribute(User $user): AccessContribution
    {
        $counts = InstituteApplication::query()
            ->where('applicant_user_id', $user->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status in (?, ?, ?) then 1 else 0 end) as open', array_map(fn (ApplicationStatus $status) => $status->value, ApplicationStatus::open()))
            ->toBase()
            ->first();

        $open = (int) ($counts->open ?? 0);
        $max = (int) config('vth.institutes.max_open_applications');

        return new AccessContribution(attributes: [
            'applicant' => [
                'applications' => (int) ($counts->total ?? 0),
                'open_applications' => $open,
                'max_open_applications' => $max,
                'can_create_application' => $open < $max,
            ],
        ]);
    }
}

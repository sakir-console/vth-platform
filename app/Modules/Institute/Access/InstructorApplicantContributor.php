<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\AccessContribution;
use App\Modules\IdentityAccess\Access\ContributesAccountAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;

/**
 * Adds the instructor applicant summary to /me. Applying grants no
 * institute access; approval does, through a membership.
 */
final class InstructorApplicantContributor implements ContributesAccountAccess
{
    public function contribute(User $user): AccessContribution
    {
        $counts = InstructorApplication::query()
            ->where('applicant_user_id', $user->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as open', array_map(fn (InstructorApplicationStatus $status) => $status->value, InstructorApplicationStatus::open()))
            ->toBase()
            ->first();

        $open = (int) ($counts->open ?? 0);
        $max = (int) config('vth.instructors.max_open_applications');

        return new AccessContribution(attributes: [
            'instructor_applicant' => [
                'applications' => (int) ($counts->total ?? 0),
                'open_applications' => $open,
                'max_open_applications' => $max,
                'can_apply' => $open < $max,
            ],
        ]);
    }
}

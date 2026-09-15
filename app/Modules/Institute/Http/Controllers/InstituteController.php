<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\CompleteInstituteSetup;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Support\InstructorCredentialEligibility;
use App\Modules\Institute\Support\StudentCredentialEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Institute Admin panel data for the institute in the request path. The
 * institute and membership come from ResolveInstituteMembership; each
 * endpoint checks its institute permission.
 */
final class InstituteController extends Controller
{
    public function show(CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteProfileView);

        return response()->json(['data' => InstitutePresenter::forInstituteAdmin($context)]);
    }

    public function memberships(CurrentInstitute $context, InstructorCredentialEligibility $eligibility, StudentCredentialEligibility $students): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteMembershipsView);
        $canReissue = $context->can(PermissionKey::InstituteInstructorCredentialsReissue);
        $canReissueStudents = $context->can(PermissionKey::InstituteStudentCredentialsReissue);

        $memberships = InstituteMembership::query()
            ->where('institute_id', $context->institute->id)
            ->with(['user', 'roles'])
            ->orderBy('activated_at')
            ->orderBy('id')
            ->get();
        $isStudent = fn (InstituteMembership $membership): bool => $membership->roles->contains('key', RoleKey::Student->value);

        // Verified guardians of this institute's students, only for viewers of guardian links.
        $verifiedGuardians = $context->can(PermissionKey::InstituteGuardianLinksView)
            ? GuardianStudentLink::query()
                ->where('institute_id', $context->institute->id)
                ->where('status', GuardianLinkStatus::Verified)
                ->whereIn('student_user_id', $memberships->filter($isStudent)->pluck('user_id'))
                ->selectRaw('student_user_id, count(*) as total')
                ->groupBy('student_user_id')
                ->pluck('total', 'student_user_id')
            : null;

        return response()->json([
            'data' => $memberships
                ->map(fn (InstituteMembership $membership) => [
                    ...InstitutePresenter::membership($membership),
                    // A display hint only; the reissue action re-checks every condition under lock.
                    'temporary_password_reissuable' => $membership->roles->pluck('key')->all() === [RoleKey::Student->value]
                        ? $canReissueStudents && $students->reissuable($membership->user, $context->institute->id)
                        : $canReissue && $eligibility->reissuable($membership->user, $context->institute->id),
                    ...($verifiedGuardians !== null && $isStudent($membership)
                        ? ['verified_guardians' => (int) ($verifiedGuardians[$membership->user_id] ?? 0)]
                        : []),
                ])
                ->all(),
        ]);
    }

    public function application(CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteApplicationHistoryView);

        $application = InstituteApplication::query()->findOrFail((string) $context->institute->source_application_id);

        return response()->json(['data' => ApplicationPresenter::forInstituteAdmin($application)]);
    }

    public function completeSetup(Request $request, CurrentInstitute $context, CompleteInstituteSetup $complete): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteSetupComplete);

        /** @var User $user */
        $user = $request->user();
        $institute = $complete->handle($user, $context);

        return response()->json(['data' => InstitutePresenter::forInstituteAdmin(new CurrentInstitute($institute, $context->membership, $context->permissions))]);
    }
}

<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\CompleteInstituteSetup;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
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

        return response()->json([
            'data' => InstituteMembership::query()
                ->where('institute_id', $context->institute->id)
                ->with(['user', 'roles'])
                ->orderBy('activated_at')
                ->orderBy('id')
                ->get()
                ->map(fn (InstituteMembership $membership) => [
                    ...InstitutePresenter::membership($membership),
                    // A display hint only; the reissue action re-checks every condition under lock.
                    'temporary_password_reissuable' => $membership->roles->pluck('key')->all() === [RoleKey::Student->value]
                        ? $canReissueStudents && $students->reissuable($membership->user, $context->institute->id)
                        : $canReissue && $eligibility->reissuable($membership->user, $context->institute->id),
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

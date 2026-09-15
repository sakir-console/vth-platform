<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\UpdateMemberPermissions;
use App\Modules\Institute\Http\Requests\UpdateMemberPermissionsRequest;
use App\Modules\Institute\Http\Resources\MemberPermissionsPresenter;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Instructor permission grants for a membership of the institute in the
 * path. Memberships of other institutes answer 404. The membership ID is read
 * from the route by name ({institute} precedes it).
 */
final class InstituteMemberPermissionController extends Controller
{
    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteInstructorPermissionsView);

        $membership = InstituteMembership::query()->where('institute_id', $context->institute->id)->findOrFail((string) $request->route('membership'));

        return $this->detail($membership, $request, $context);
    }

    public function update(UpdateMemberPermissionsRequest $request, CurrentInstitute $context, UpdateMemberPermissions $action): JsonResponse
    {
        $membership = $action->handle($this->user($request), $context->institute->id, (string) $request->route('membership'), $request->revision(), $request->changes());

        return $this->detail($membership, $request, $context);
    }

    private function detail(InstituteMembership $membership, Request $request, CurrentInstitute $context): JsonResponse
    {
        return response()->json(['data' => MemberPermissionsPresenter::forInstitute($membership->fresh() ?? $membership, $this->user($request), $context)]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

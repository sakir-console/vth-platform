<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\CreateInstructorAccount;
use App\Modules\Institute\Actions\ReissueInstructorTemporaryPassword;
use App\Modules\Institute\Actions\ReissueStudentTemporaryPassword;
use App\Modules\Institute\Http\Requests\CreateInstructorAccountRequest;
use App\Modules\Institute\Http\Requests\ReissueTemporaryPasswordRequest;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Institute Admin instructor accounts. A temporary password appears only in
 * the response that created or replaced it, which must not be cached.
 */
final class InstituteInstructorAccountController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

    public function store(CreateInstructorAccountRequest $request, CurrentInstitute $context, CreateInstructorAccount $create): JsonResponse
    {
        $admin = $this->user($request);

        [$membership, $application, $password, $expiresAt] = $create->handle(
            $admin,
            $context,
            $request->currentPassword(),
            $request->displayName(),
            $request->identifiers(),
            $request->designation(),
            $request->locale(),
        );

        return response()->json([
            'data' => [
                'membership' => InstitutePresenter::membership($membership),
                'application' => InstructorApplicationPresenter::forReviewer($application, $admin, $context),
                'credentials' => ['temporary_password' => $password, 'expires_at' => $expiresAt->toIso8601String()],
            ],
        ], 201, self::NO_STORE);
    }

    public function reissue(ReissueTemporaryPasswordRequest $request, CurrentInstitute $context, ReissueInstructorTemporaryPassword $instructors, ReissueStudentTemporaryPassword $students): JsonResponse
    {
        // Read by name: the {institute} segment precedes it and is resolved only from the user's own membership.
        $membershipId = (string) $request->route('membership');
        $roles = InstituteMembership::query()->whereKey($membershipId)->where('institute_id', $context->institute->id)->with('roles')->first()?->roles->pluck('key')->all();

        // The target's roles choose the permission and eligibility rules; each action re-checks both under lock.
        [$password, $expiresAt] = $roles === [RoleKey::Student->value]
            ? $students->handle($this->user($request), $context, $request->currentPassword(), $membershipId)
            : $instructors->handle($this->user($request), $context, $request->currentPassword(), $membershipId);

        return response()->json([
            'data' => ['credentials' => ['temporary_password' => $password, 'expires_at' => $expiresAt->toIso8601String()]],
        ], 200, self::NO_STORE);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

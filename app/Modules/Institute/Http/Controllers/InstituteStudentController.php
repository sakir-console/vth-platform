<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\AddStudentGuardian;
use App\Modules\Institute\Actions\ApproveStudentApplication;
use App\Modules\Institute\Actions\CreateStudentAccount;
use App\Modules\Institute\Actions\DecideGuardianLink;
use App\Modules\Institute\Actions\DecideStudentApplication;
use App\Modules\Institute\Http\Requests\GuardianLinkDecisionRequest;
use App\Modules\Institute\Http\Requests\InstituteStudentListRequest;
use App\Modules\Institute\Http\Requests\StudentAccountRequest;
use App\Modules\Institute\Http\Requests\StudentReviewDecisionRequest;
use App\Modules\Institute\Http\Resources\GuardianLinkResource;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
use App\Modules\Institute\Http\Resources\StudentApplicationSummaryResource;
use App\Modules\Institute\Http\Resources\StudentGuardianPresenter;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/**
 * Institute Admin student onboarding for the institute in the path: student
 * applications, student and guardian accounts, and guardian links. Record IDs
 * are read from the route by name ({institute} precedes them). Temporary
 * passwords appear only in the response that created them, which must not be
 * cached.
 */
final class InstituteStudentController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

    public function applications(InstituteStudentListRequest $request, CurrentInstitute $context): AnonymousResourceCollection
    {
        return StudentApplicationSummaryResource::collection($request->applications($context->institute->id)->paginate($request->perPage()));
    }

    public function application(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteStudentApplicationsView);

        return $this->applicationDetail($request, $context, StudentApplication::query()->where('institute_id', $context->institute->id)->findOrFail($this->id($request, 'application')));
    }

    public function requestInformation(StudentReviewDecisionRequest $request, CurrentInstitute $context, DecideStudentApplication $action): JsonResponse
    {
        return $this->applicationDetail($request, $context, $action->requestInformation($this->user($request), $context, $this->id($request, 'application'), $request->version(), (string) $request->visibleNote(), $request->internalNote()));
    }

    public function approve(StudentReviewDecisionRequest $request, CurrentInstitute $context, ApproveStudentApplication $action): JsonResponse
    {
        return $this->applicationDetail($request, $context, $action->handle($this->user($request), $context, $this->id($request, 'application'), $request->version(), $request->visibleNote(), $request->internalNote()));
    }

    public function reject(StudentReviewDecisionRequest $request, CurrentInstitute $context, DecideStudentApplication $action): JsonResponse
    {
        return $this->applicationDetail($request, $context, $action->reject($this->user($request), $context, $this->id($request, 'application'), $request->version(), (string) $request->visibleNote(), $request->internalNote()));
    }

    public function links(InstituteStudentListRequest $request, CurrentInstitute $context): AnonymousResourceCollection
    {
        return GuardianLinkResource::collection($request->links($context->institute->id)->paginate($request->perPage()));
    }

    /**
     * Verified guardians of one Student member of this institute. Other
     * institutes' memberships and non-student members answer 404.
     */
    public function studentGuardians(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteGuardianLinksView);

        $membership = InstituteMembership::query()
            ->where('institute_id', $context->institute->id)
            ->whereHas('roles', fn ($role) => $role->where('key', RoleKey::Student->value))
            ->findOrFail($this->id($request, 'membership'));

        return response()->json(['data' => StudentGuardianPresenter::verifiedGuardians($membership)], 200, self::NO_STORE);
    }

    public function verifyLink(GuardianLinkDecisionRequest $request, CurrentInstitute $context, DecideGuardianLink $action): JsonResponse
    {
        return $this->linkDetail($request, $context, $action->verify($this->user($request), $context, $this->id($request, 'link'), $request->version()));
    }

    public function rejectLink(GuardianLinkDecisionRequest $request, CurrentInstitute $context, DecideGuardianLink $action): JsonResponse
    {
        return $this->linkDetail($request, $context, $action->reject($this->user($request), $context, $this->id($request, 'link'), $request->version(), $request->reason(), $request->internalNote()));
    }

    public function revokeLink(GuardianLinkDecisionRequest $request, CurrentInstitute $context, DecideGuardianLink $action): JsonResponse
    {
        return $this->linkDetail($request, $context, $action->revoke($this->user($request), $context, $this->id($request, 'link'), $request->version(), $request->reason(), $request->internalNote()));
    }

    public function makePrimary(GuardianLinkDecisionRequest $request, CurrentInstitute $context, DecideGuardianLink $action): JsonResponse
    {
        return $this->linkDetail($request, $context, $action->makePrimary($this->user($request), $context, $this->id($request, 'link'), $request->version()));
    }

    public function store(StudentAccountRequest $request, CurrentInstitute $context, CreateStudentAccount $create): JsonResponse
    {
        $admin = $this->user($request);
        $result = $create->handle($admin, $context, $request->currentPassword(), $request->displayName(), $request->locale(), $request->guardian());

        return response()->json(['data' => [
            'membership' => InstitutePresenter::membership($result['membership']),
            'username' => $result['username'],
            'credentials' => self::credentials($result['credentials']),
            'guardian' => $result['guardian'] === null ? null : $this->guardianResult($admin, $context, $result['guardian']),
        ]], 201, self::NO_STORE);
    }

    public function addGuardian(StudentAccountRequest $request, CurrentInstitute $context, AddStudentGuardian $add): JsonResponse
    {
        $admin = $this->user($request);
        $guardian = (array) $request->guardian();
        $result = $add->handle($admin, $context, $request->currentPassword(), $this->id($request, 'membership'), $guardian['display_name'], $guardian['identifiers'], $guardian['relationship'], $request->locale());

        return response()->json(['data' => $this->guardianResult($admin, $context, $result)], 201, self::NO_STORE);
    }

    /**
     * @param  array{state: string, link: GuardianStudentLink, credentials: array{temporary_password: string, expires_at: Carbon}|null}  $result
     * @return array<string, mixed>
     */
    private function guardianResult(User $admin, CurrentInstitute $context, array $result): array
    {
        return [
            'state' => $result['state'],
            'link' => StudentGuardianPresenter::linkForInstitute($result['link']->fresh() ?? $result['link'], $admin, $context),
            'credentials' => $result['credentials'] === null ? null : self::credentials($result['credentials']),
        ];
    }

    /**
     * @param  array{temporary_password: string, expires_at: Carbon}  $credentials
     * @return array{temporary_password: string, expires_at: string}
     */
    private static function credentials(array $credentials): array
    {
        return ['temporary_password' => $credentials['temporary_password'], 'expires_at' => $credentials['expires_at']->toIso8601String()];
    }

    private function applicationDetail(Request $request, CurrentInstitute $context, StudentApplication $application): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::forReviewer($application->fresh() ?? $application, $this->user($request), $context)]);
    }

    private function linkDetail(Request $request, CurrentInstitute $context, GuardianStudentLink $link): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::linkForInstitute($link->fresh() ?? $link, $this->user($request), $context)]);
    }

    private function id(Request $request, string $parameter): string
    {
        return (string) $request->route($parameter);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

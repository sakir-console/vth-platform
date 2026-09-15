<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Institute\Actions\RegisterGuardian;
use App\Modules\Institute\Actions\RequestGuardianLink;
use App\Modules\Institute\Actions\RespondToGuardianLink;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Http\Requests\RegisterGuardianRequest;
use App\Modules\Institute\Http\Requests\StoreGuardianLinkRequest;
use App\Modules\Institute\Http\Requests\VersionRequest;
use App\Modules\Institute\Http\Resources\GuardianLinkResource;
use App\Modules\Institute\Http\Resources\StudentGuardianPresenter;
use App\Modules\Institute\Models\GuardianStudentLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Guardian registration, dashboard, own links and verified children. Links
 * and applications of other people answer 404; a child answers 404 unless the
 * signed-in guardian's own link to that child is verified.
 */
final class GuardianController extends Controller
{
    public function register(RegisterGuardianRequest $request, RegisterGuardian $register): JsonResponse
    {
        [, $sessionStarted] = $register->handle($request, $request->displayName(), $request->identifiers(), $request->password(), $request->locale());

        return response()->json(['data' => ['session_started' => $sessionStarted]], 201);
    }

    public function overview(Request $request): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::overview($this->user($request))]);
    }

    public function links(ListRequest $request): AnonymousResourceCollection
    {
        return GuardianLinkResource::collection(
            GuardianStudentLink::query()->where('guardian_user_id', $this->user($request)->id)->with(['institute', 'student'])->orderByDesc('created_at')->orderByDesc('id')->paginate($request->perPage()),
        );
    }

    public function requestLink(StoreGuardianLinkRequest $request, RequestGuardianLink $action): JsonResponse
    {
        $link = $action->handle($this->user($request), $request->instituteId(), $request->username(), $request->relationship());

        return response()->json(['data' => StudentGuardianPresenter::linkForGuardian($link)], 202);
    }

    public function withdrawLink(VersionRequest $request, RespondToGuardianLink $action): JsonResponse
    {
        return $this->link($action->withdraw($this->user($request), $this->linkId($request), $request->version()));
    }

    public function acceptLink(VersionRequest $request, RespondToGuardianLink $action): JsonResponse
    {
        return $this->link($action->accept($this->user($request), $this->linkId($request), $request->version()));
    }

    public function declineLink(VersionRequest $request, RespondToGuardianLink $action): JsonResponse
    {
        return $this->link($action->decline($this->user($request), $this->linkId($request), $request->version()));
    }

    public function revokeLink(VersionRequest $request, RespondToGuardianLink $action): JsonResponse
    {
        [$link, $remaining] = $action->revoke($this->user($request), $this->linkId($request), $request->version());

        return response()->json(['data' => [...StudentGuardianPresenter::linkForGuardian($link->fresh() ?? $link), 'remaining_verified_guardians' => $remaining]]);
    }

    public function child(CurrentGuardianChild $child): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::child($child)]);
    }

    private function link(GuardianStudentLink $link): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::linkForGuardian($link->fresh() ?? $link)]);
    }

    private function linkId(Request $request): string
    {
        return (string) $request->route('link');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

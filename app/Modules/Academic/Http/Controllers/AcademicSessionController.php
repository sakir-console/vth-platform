<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ActivateAcademicSession;
use App\Modules\Academic\Actions\CloseAcademicSession;
use App\Modules\Academic\Actions\CreateAcademicSession;
use App\Modules\Academic\Actions\UpdateAcademicSession;
use App\Modules\Academic\Http\Requests\AcademicSessionListRequest;
use App\Modules\Academic\Http\Requests\CloseAcademicSessionRequest;
use App\Modules\Academic\Http\Requests\StoreAcademicSessionRequest;
use App\Modules\Academic\Http\Requests\StructureVersionRequest;
use App\Modules\Academic\Http\Requests\UpdateAcademicSessionRequest;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Http\Resources\AcademicSessionResource;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Academic sessions of the institute in the path. Sessions of other
 * institutes answer 404; IDs are read from the route by name.
 */
final class AcademicSessionController extends Controller
{
    public function index(AcademicSessionListRequest $request, CurrentInstitute $context): AnonymousResourceCollection
    {
        return AcademicSessionResource::collection($request->sessions($context->institute->id)->paginate($request->perPage()));
    }

    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteAcademicStructureView);

        return $this->detail(AcademicLocks::find(AcademicSession::class, $context->institute->id, $this->sessionId($request)), $context);
    }

    public function store(StoreAcademicSessionRequest $request, CurrentInstitute $context, CreateAcademicSession $action): JsonResponse
    {
        $session = $action->handle($this->user($request), $context->institute->id, $request->sessionName(), $request->startsOn(), $request->endsOn());

        return $this->detail($session, $context, 201);
    }

    public function update(UpdateAcademicSessionRequest $request, CurrentInstitute $context, UpdateAcademicSession $action): JsonResponse
    {
        $session = $action->handle($this->user($request), $context->institute->id, $this->sessionId($request), $request->version(), $request->sessionName(), $request->startsOn(), $request->endsOn());

        return $this->detail($session, $context);
    }

    public function activate(StructureVersionRequest $request, CurrentInstitute $context, ActivateAcademicSession $action): JsonResponse
    {
        return $this->detail($action->handle($this->user($request), $context->institute->id, $this->sessionId($request), $request->version()), $context);
    }

    public function close(CloseAcademicSessionRequest $request, CurrentInstitute $context, CloseAcademicSession $action): JsonResponse
    {
        return $this->detail($action->handle($this->user($request), $context->institute->id, $this->sessionId($request), $request->version()), $context);
    }

    private function detail(AcademicSession $session, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        return response()->json(['data' => AcademicPresenter::sessionDetail($session->refresh(), $context)], $status);
    }

    private function sessionId(Request $request): string
    {
        return (string) $request->route('academicSession');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

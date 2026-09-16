<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ManageAcademicStructure;
use App\Modules\Academic\Http\Requests\StoreSessionClassRequest;
use App\Modules\Academic\Http\Requests\StructureVersionRequest;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SessionClassController extends Controller
{
    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteAcademicStructureView);

        return $this->detail(AcademicLocks::find(SessionClass::class, $context->institute->id, (string) $request->route('sessionClass')), $context);
    }

    public function store(StoreSessionClassRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        $class = $action->addClass($this->user($request), $context->institute->id, (string) $request->route('academicSession'), $request->levelId());

        return $this->detail($class, $context, 201);
    }

    public function archive(StructureVersionRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        return $this->detail($action->archiveClass($this->user($request), $context->institute->id, (string) $request->route('sessionClass'), $request->version()), $context);
    }

    private function detail(SessionClass $class, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        return response()->json(['data' => AcademicPresenter::classDetail($class->refresh(), $context)], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

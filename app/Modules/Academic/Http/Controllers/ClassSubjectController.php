<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ManageAcademicStructure;
use App\Modules\Academic\Http\Requests\StoreClassSubjectRequest;
use App\Modules\Academic\Http\Requests\StructureVersionRequest;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Subjects of a session class; responses are the class detail.
 */
final class ClassSubjectController extends Controller
{
    public function store(StoreClassSubjectRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        $classSubject = $action->addSubject($this->user($request), $context->institute->id, (string) $request->route('sessionClass'), $request->subjectId());

        return $this->detail($classSubject->session_class_id, $context, 201);
    }

    public function archive(StructureVersionRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        $classSubject = $action->archiveSubject($this->user($request), $context->institute->id, (string) $request->route('classSubject'), $request->version());

        return $this->detail($classSubject->session_class_id, $context);
    }

    private function detail(string $classId, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        return response()->json(['data' => AcademicPresenter::classDetail(SessionClass::query()->findOrFail($classId), $context)], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

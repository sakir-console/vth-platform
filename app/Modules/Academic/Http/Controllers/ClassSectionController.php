<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ManageAcademicStructure;
use App\Modules\Academic\Http\Requests\ClassSectionRequest;
use App\Modules\Academic\Http\Requests\StructureVersionRequest;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClassSectionController extends Controller
{
    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteAcademicStructureView);

        return $this->detail(AcademicLocks::find(ClassSection::class, $context->institute->id, (string) $request->route('classSection')), $context);
    }

    public function store(ClassSectionRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        $section = $action->addSection($this->user($request), $context->institute->id, (string) $request->route('sessionClass'), $request->sectionName());

        return $this->detail($section, $context, 201);
    }

    public function update(ClassSectionRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        $section = $action->renameSection($this->user($request), $context->institute->id, (string) $request->route('classSection'), $request->sectionName(), $request->version());

        return $this->detail($section, $context);
    }

    public function archive(StructureVersionRequest $request, CurrentInstitute $context, ManageAcademicStructure $action): JsonResponse
    {
        return $this->detail($action->archiveSection($this->user($request), $context->institute->id, (string) $request->route('classSection'), $request->version()), $context);
    }

    private function detail(ClassSection $section, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        return response()->json(['data' => AcademicPresenter::sectionDetail($section->refresh(), $context)], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

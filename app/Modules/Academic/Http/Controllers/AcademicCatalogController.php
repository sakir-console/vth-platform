<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The read-only global catalog of academic levels and subjects.
 */
final class AcademicCatalogController extends Controller
{
    public function institute(CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteAcademicStructureView);

        return response()->json(['data' => AcademicPresenter::catalog()]);
    }

    public function platform(): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformAcademicCatalogView->value);

        return response()->json(['data' => AcademicPresenter::catalog()]);
    }
}

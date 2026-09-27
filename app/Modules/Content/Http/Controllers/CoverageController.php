<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Http\Resources\CoveragePresenter;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The lesson coverage of a curriculum's current version (route 16, D-140):
 * topics × variants and concept lessons, read-only.
 */
final class CoverageController extends Controller
{
    public function show(Request $request, LessonPlacement $placement): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformContentView->value);

        $curriculum = Curriculum::query()->find(strtolower((string) $request->route('curriculum'))) ?? throw new NotFoundHttpException;

        return response()->json(['data' => CoveragePresenter::coverage($curriculum, $placement)]);
    }
}

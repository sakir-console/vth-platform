<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Http\Requests\MisconceptionCatalogueRequest;
use App\Modules\Content\Http\Resources\MisconceptionCataloguePresenter;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Studio misconception catalogue with usage counts (C1, spec §7.2):
 * authored content only, no learner data (D-223), read without locks. The
 * shown version is the requested one (a version of that curriculum, else
 * 404), else the current published one, else the open draft, else none
 * (`curriculum_version: null`, no misconceptions).
 */
final class MisconceptionCatalogueController extends Controller
{
    /**
     * C1: GET /admin/misconceptions.
     */
    public function index(MisconceptionCatalogueRequest $request, LessonPlacement $placement): JsonResponse
    {
        $curriculum = Curriculum::query()->find($request->curriculumId()) ?? throw new NotFoundHttpException;

        return response()->json(['data' => MisconceptionCataloguePresenter::catalogue($curriculum, $this->shown($curriculum, $request->curriculumVersionId()), $placement)]);
    }

    private function shown(Curriculum $curriculum, ?string $versionId): ?CurriculumVersion
    {
        $versions = CurriculumVersion::query()->where('curriculum_id', $curriculum->id);

        if ($versionId !== null) {
            return $versions->whereKey($versionId)->first() ?? throw new NotFoundHttpException;
        }

        return (clone $versions)->where('status', CurriculumVersionStatus::Published->value)->first()
            ?? $versions->whereIn('status', [CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value])->first();
    }
}

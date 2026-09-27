<?php

namespace App\Modules\Curriculum\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Curriculum\Http\Requests\LearningConceptListRequest;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Support\Api\PageResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The concept registry of a subject (route 15), in key order.
 */
final class LearningConceptController extends Controller
{
    public function index(LearningConceptListRequest $request): JsonResponse
    {
        $page = LearningConcept::query()
            ->where('subject_id', $request->subjectId())
            ->when($request->search(), fn (Builder $query, string $term) => $query->where('key', 'like', $term))
            ->orderBy('key')
            ->paginate($request->perPage())
            ->withQueryString();

        return PageResponse::json($page, fn (LearningConcept $concept): array => CurriculumPresenter::concept($concept));
    }
}

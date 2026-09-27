<?php

namespace App\Modules\Curriculum\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Curriculum\Actions\CreateCurriculum;
use App\Modules\Curriculum\Http\Requests\StoreCurriculumRequest;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Curricula of catalog offerings (routes 4–6). Route values are read by
 * name; there is no implicit model binding.
 */
final class CurriculumController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformCurriculumView->value);

        return response()->json(['data' => CurriculumPresenter::offerings($this->user($request))]);
    }

    public function store(StoreCurriculumRequest $request, CreateCurriculum $create): JsonResponse
    {
        $curriculum = $create->handle($this->user($request), $request->levelId(), $request->subjectId());

        return response()->json(['data' => CurriculumPresenter::detail($curriculum->refresh(), $this->user($request))], 201);
    }

    public function show(Request $request): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformCurriculumView->value);
        $curriculum = Curriculum::query()->find((string) $request->route('curriculum')) ?? throw new NotFoundHttpException;

        return response()->json(['data' => CurriculumPresenter::detail($curriculum, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

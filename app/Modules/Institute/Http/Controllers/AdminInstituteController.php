<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\AdminInstituteIndexRequest;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
use App\Modules\Institute\Http\Resources\InstituteSummaryResource;
use App\Modules\Institute\Models\Institute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class AdminInstituteController extends Controller
{
    public function index(AdminInstituteIndexRequest $request): AnonymousResourceCollection
    {
        return InstituteSummaryResource::collection($request->filteredQuery()->paginate($request->perPage()));
    }

    public function show(string $institute): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformInstitutesView->value);

        return response()->json(['data' => InstitutePresenter::forPlatform(Institute::query()->findOrFail($institute))]);
    }
}

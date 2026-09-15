<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institute\Http\Requests\InstituteDirectoryRequest;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use App\Modules\Institute\Models\Institute;
use Illuminate\Http\JsonResponse;

/**
 * Public search of institutes that accept instructor applications.
 */
final class InstituteDirectoryController extends Controller
{
    public function index(InstituteDirectoryRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $request->results()->map(fn (Institute $institute) => InstructorApplicationPresenter::directoryEntry($institute))->all(),
        ]);
    }
}

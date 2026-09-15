<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Http\Resources\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController extends Controller
{
    /**
     * Always 200: JsonResource would answer 201 when the account row was
     * created earlier in the same request lifecycle.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return (new MeResource($request->user()))->response()->setStatusCode(200);
    }
}

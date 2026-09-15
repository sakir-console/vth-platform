<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institute\Actions\RegisterApplicant;
use App\Modules\Institute\Http\Requests\RegisterApplicantRequest;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use Illuminate\Http\JsonResponse;

/**
 * New visitors: account and draft application. Browser clients are signed
 * in with a session; token clients sign in afterwards with POST
 * /api/v1/auth/tokens.
 */
final class ApplicantRegistrationController extends Controller
{
    public function store(RegisterApplicantRequest $request, RegisterApplicant $register): JsonResponse
    {
        [, $application, $sessionStarted] = $register->handle(
            $request,
            $request->displayName(),
            $request->identifiers(),
            $request->password(),
            $request->locale(),
            $request->values(),
        );

        return response()->json([
            'data' => [
                'application' => ApplicationPresenter::forApplicant($application->fresh() ?? $application),
                'session_started' => $sessionStarted,
            ],
        ], 201);
    }
}

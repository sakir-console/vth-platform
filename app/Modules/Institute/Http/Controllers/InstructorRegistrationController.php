<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institute\Actions\RegisterInstructorApplicant;
use App\Modules\Institute\Http\Requests\RegisterInstructorRequest;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use Illuminate\Http\JsonResponse;

/**
 * New visitors: account and instructor application. Browser clients are
 * signed in with a session; token clients sign in afterwards.
 */
final class InstructorRegistrationController extends Controller
{
    public function store(RegisterInstructorRequest $request, RegisterInstructorApplicant $register): JsonResponse
    {
        [, $application, $sessionStarted] = $register->handle(
            $request,
            $request->displayName(),
            $request->identifiers(),
            $request->password(),
            $request->locale(),
            $request->instituteId(),
            $request->values(),
        );

        return response()->json([
            'data' => [
                'application' => InstructorApplicationPresenter::forApplicant($application->fresh() ?? $application),
                'session_started' => $sessionStarted,
            ],
        ], 201);
    }
}

<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\IssueApiToken;
use App\Modules\IdentityAccess\Http\Requests\IssueTokenRequest;
use App\Modules\IdentityAccess\Http\Resources\AccessTokenResource;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Device tokens for the Flutter app.
 */
final class TokenController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return AccessTokenResource::collection($user->tokens()->orderByDesc('created_at')->orderByDesc('id')->get());
    }

    public function store(IssueTokenRequest $request, IssueApiToken $issueApiToken): JsonResponse
    {
        [$token, $user] = $issueApiToken->handle(
            $request,
            $request->identifier(),
            $request->password(),
            $request->loginMode(),
            $request->deviceName(),
            $request->requestedAbilities(),
        );

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
                'abilities' => $token->accessToken->abilities,
                'must_change_password' => $user->must_change_password,
            ],
        ], 201);
    }

    /**
     * Only tokens owned by the signed-in user can be found, so another user's
     * token answers 404 without revealing that it exists.
     */
    public function destroy(Request $request, int $token): Response
    {
        /** @var User $user */
        $user = $request->user();

        $user->tokens()->whereKey($token)->firstOrFail()->delete();

        return response()->noContent();
    }
}

<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Support\Api\ApiErrorCode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Signs the app out by revoking the token that made this request.
 */
final class CurrentTokenController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            throw new AccountAccessDenied(ApiErrorCode::TokenRequired);
        }

        $token->delete();

        return response()->noContent();
    }
}

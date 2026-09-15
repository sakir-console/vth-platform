<?php

namespace App\Modules\IdentityAccess\Http\Middleware;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks routes until a required password change is done. Apply it to every
 * route except reading the account, changing the password, updating
 * preferences and signing out.
 */
final class EnsurePasswordIsCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password) {
            throw new AccountAccessDenied(ApiErrorCode::PasswordChangeRequired);
        }

        return $next($request);
    }
}

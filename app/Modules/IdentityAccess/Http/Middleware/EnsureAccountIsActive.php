<?php

namespace App\Modules\IdentityAccess\Http\Middleware;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-checks the account status on every authenticated request. When an
 * account is no longer active, the session or token that made the request
 * is ended immediately.
 */
final class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->status->canAuthenticate()) {
            return $next($request);
        }

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } elseif ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        throw match ($user->status) {
            AccountStatus::Pending => new AccountAccessDenied(ApiErrorCode::AccountPending),
            AccountStatus::Suspended => new AccountAccessDenied(ApiErrorCode::AccountSuspended),
            default => new AuthenticationException,
        };
    }
}

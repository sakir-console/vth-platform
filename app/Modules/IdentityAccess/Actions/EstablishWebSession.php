<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Starts a browser session for an account whose credentials were just
 * verified or created. The session ID and CSRF token are regenerated; a
 * previously signed-in user is signed out first.
 */
final class EstablishWebSession
{
    public function handle(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            throw new AccountAccessDenied(ApiErrorCode::SessionRequired);
        }

        $guard = Auth::guard('web');

        if ($guard->check()) {
            $guard->logout();
        }

        $guard->login($user);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        $user->forceFill(['last_login_at' => now()])->save();
    }
}

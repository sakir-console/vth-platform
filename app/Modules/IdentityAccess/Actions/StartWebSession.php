<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Auth\AuthenticateUser;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginMode;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs a browser in with a Sanctum cookie session. The session ID and CSRF
 * token are regenerated; a previously signed-in user is signed out first.
 */
final class StartWebSession
{
    public function __construct(private readonly AuthenticateUser $authenticate) {}

    public function handle(Request $request, string $identifier, #[\SensitiveParameter] string $password, ?LoginMode $mode): User
    {
        if (! $request->hasSession()) {
            throw new AccountAccessDenied(ApiErrorCode::SessionRequired);
        }

        $user = $this->authenticate->handle(LoginChannel::WebSession, $identifier, $password, $mode, $request);

        $guard = Auth::guard('web');

        if ($guard->check()) {
            $guard->logout();
        }

        $guard->login($user);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }
}

<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Support\Api\ApiErrorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

final class EndWebSession
{
    public function handle(Request $request): void
    {
        if (! $request->hasSession() || $request->user()?->currentAccessToken() instanceof PersonalAccessToken) {
            throw new AccountAccessDenied(ApiErrorCode::SessionRequired);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}

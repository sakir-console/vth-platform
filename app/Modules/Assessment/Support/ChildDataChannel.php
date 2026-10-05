<?php

namespace App\Modules\Assessment\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Child-level staff data in the signed-in browser only (D-233). The class
 * insights (T1, T2), the results (T12), the paper sheets (T13, T14) and the
 * mark entry (T15) refuse every request authenticated by a personal access
 * token, whatever its abilities (403 auth.forbidden). A first-party browser
 * request carries a Sanctum TransientToken and passes. The check sits in the
 * Form Requests, before any permission check, because a browser session's
 * TransientToken passes every ability middleware.
 */
final class ChildDataChannel
{
    public static function ensureBrowserSession(?Authenticatable $user): void
    {
        if ($user !== null && method_exists($user, 'currentAccessToken') && $user->currentAccessToken() instanceof PersonalAccessToken) {
            throw new AuthorizationException;
        }
    }
}

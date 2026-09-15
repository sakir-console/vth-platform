<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Hash;

/**
 * Re-authentication for sensitive actions such as creating credentials for
 * another person. The signed-in user's own password is part of the same
 * request, so confirmation is always recent and works identically for
 * browser sessions and API tokens (Laravel's password.confirm middleware is
 * session-only). Wrong passwords are rate limited per user with the same
 * limits as a password change.
 */
final class ConfirmCurrentPassword
{
    public const ATTEMPTS = 5;

    public const DECAY = 15 * 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    public function handle(User $user, #[\SensitiveParameter] string $password): void
    {
        $key = 'vth:password-confirm:'.$user->getKey();

        if ($this->limiter->tooManyAttempts($key, self::ATTEMPTS)) {
            throw new AuthenticationFailed(LoginFailureReason::RateLimited, max(1, $this->limiter->availableIn($key)));
        }

        $hash = User::query()->whereKey($user->getKey())->value('password');

        if (! is_string($hash) || ! Hash::check($password, $hash)) {
            $this->limiter->hit($key, self::DECAY);

            throw new AccountAccessDenied(ApiErrorCode::CurrentPasswordIncorrect, 422);
        }

        $this->limiter->clear($key);
    }
}

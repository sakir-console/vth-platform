<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Auth\AuthenticationFailed;
use App\Modules\IdentityAccess\Auth\RevokeUserAccess;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Authenticated password change. Every other session and token of the user
 * is revoked; the session or token making the request is kept (the session
 * ID is regenerated). Wrong current passwords are rate limited per user.
 */
final class ChangePassword
{
    public const ATTEMPTS = 5;

    public const DECAY = 15 * 60;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly RevokeUserAccess $revoke,
    ) {}

    public function handle(Request $request, User $user, #[\SensitiveParameter] string $currentPassword, #[\SensitiveParameter] string $newPassword): User
    {
        $key = 'vth:password-change:'.$user->getKey();

        if ($this->limiter->tooManyAttempts($key, self::ATTEMPTS)) {
            throw new AuthenticationFailed(LoginFailureReason::RateLimited, max(1, $this->limiter->availableIn($key)));
        }

        DB::transaction(function () use ($user, $currentPassword, $newPassword, $key): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($locked->password === null || ! Hash::check($currentPassword, $locked->password)) {
                $this->limiter->hit($key, self::DECAY);

                throw new AccountAccessDenied(ApiErrorCode::CurrentPasswordIncorrect, 422);
            }

            $locked->forceFill([
                'password' => $newPassword,
                'password_changed_at' => now(),
                'must_change_password' => false,
                'temporary_password_expires_at' => null,
            ])->save();
        });

        $this->limiter->clear($key);
        $user->refresh();
        $this->revoke->allExceptCurrent($user, $request);

        if ($request->hasSession() && ! $user->currentAccessToken() instanceof PersonalAccessToken) {
            $request->session()->regenerate(true);
        }

        return $user;
    }
}

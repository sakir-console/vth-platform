<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AccountAccessDenied;
use App\Modules\IdentityAccess\Auth\AuthenticateUser;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginMode;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use Illuminate\Http\Request;

/**
 * Signs a browser in with a Sanctum cookie session after verifying the
 * password.
 */
final class StartWebSession
{
    public function __construct(
        private readonly AuthenticateUser $authenticate,
        private readonly EstablishWebSession $establish,
    ) {}

    public function handle(Request $request, string $identifier, #[\SensitiveParameter] string $password, ?LoginMode $mode): User
    {
        if (! $request->hasSession()) {
            throw new AccountAccessDenied(ApiErrorCode::SessionRequired);
        }

        $user = $this->authenticate->handle(LoginChannel::WebSession, $identifier, $password, $mode, $request);

        $this->establish->handle($request, $user);

        return $user;
    }
}

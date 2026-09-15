<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Auth\AuthenticateUser;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginMode;
use App\Modules\IdentityAccess\Enums\TokenAbility;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/**
 * Issues a device token for the Flutter app. The plain token is returned
 * once; only its hash is stored. Tokens expire and each user keeps at most
 * the configured number, dropping the least recently used.
 */
final class IssueApiToken
{
    public function __construct(private readonly AuthenticateUser $authenticate) {}

    /**
     * @return array{0: NewAccessToken, 1: User}
     */
    public function handle(Request $request, string $identifier, #[\SensitiveParameter] string $password, ?LoginMode $mode, string $deviceName): array
    {
        // Authentication runs outside the transaction so failure history is kept.
        $user = $this->authenticate->handle(LoginChannel::ApiToken, $identifier, $password, $mode, $request, $deviceName);

        $token = DB::transaction(function () use ($user, $deviceName): NewAccessToken {
            $token = $user->createToken(
                $deviceName,
                $user->must_change_password ? TokenAbility::passwordChangeOnly() : TokenAbility::standard(),
                now()->addDays((int) config('vth.auth.token_ttl_days')),
            );

            $stale = $user->tokens()
                ->orderByRaw('COALESCE(last_used_at, created_at) DESC')
                ->orderByDesc('id')
                ->skip((int) config('vth.auth.token_max_per_user'))
                ->take(PHP_INT_MAX)
                ->pluck('id');

            if ($stale->isNotEmpty()) {
                $user->tokens()->whereKey($stale->all())->delete();
            }

            $user->forceFill(['last_login_at' => now()])->save();

            return $token;
        });

        return [$token, $user];
    }
}

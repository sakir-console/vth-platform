<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Access\PlatformAccess;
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
 *
 * Every token receives the standard account abilities. Requested extra
 * abilities are added when the account may hold them; platform abilities
 * need a platform role at issue time. Abilities never grow afterwards.
 */
final class IssueApiToken
{
    public function __construct(
        private readonly AuthenticateUser $authenticate,
        private readonly PlatformAccess $platformAccess,
    ) {}

    /**
     * @param  list<TokenAbility>  $requestedAbilities
     * @return array{0: NewAccessToken, 1: User}
     */
    public function handle(Request $request, string $identifier, #[\SensitiveParameter] string $password, ?LoginMode $mode, string $deviceName, array $requestedAbilities = []): array
    {
        // Authentication runs outside the transaction so failure history is kept.
        $user = $this->authenticate->handle(LoginChannel::ApiToken, $identifier, $password, $mode, $request, $deviceName);

        $abilities = $user->must_change_password ? TokenAbility::passwordChangeOnly() : $this->abilities($user, $requestedAbilities);

        $token = DB::transaction(function () use ($user, $deviceName, $abilities): NewAccessToken {
            $token = $user->createToken(
                $deviceName,
                $abilities,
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

    /**
     * @param  list<TokenAbility>  $requested
     * @return list<string>
     */
    private function abilities(User $user, array $requested): array
    {
        $holdsPlatformRole = $this->platformAccess->roles($user) !== [];
        $extra = [];

        foreach (TokenAbility::requestable() as $ability) {
            if (in_array($ability, $requested, true) && ($holdsPlatformRole || ! $ability->requiresPlatformRole())) {
                $extra[] = $ability->value;
            }
        }

        return [...TokenAbility::standard(), ...$extra];
    }
}

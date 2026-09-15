<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Enums\LoginResult;
use App\Modules\IdentityAccess\Models\LoginHistory;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Http\Request;

/**
 * Writes a login_histories row for an existing account. Attempts for unknown
 * identifiers are not recorded, and no credential or request body is stored.
 */
final class RecordLoginAttempt
{
    public function handle(
        ?User $user,
        LoginChannel $channel,
        IdentityType $identifierType,
        LoginResult $result,
        ?LoginFailureReason $reason,
        Request $request,
        ?string $deviceName = null,
    ): void {
        if ($user === null) {
            return;
        }

        LoginHistory::query()->create([
            'user_id' => $user->getKey(),
            'channel' => $channel,
            'identifier_type' => $identifierType,
            'result' => $result,
            'failure_reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => self::limit($request->userAgent(), 255),
            'device_name' => self::limit($deviceName, 100),
            'occurred_at' => now(),
        ]);
    }

    private static function limit(?string $value, int $length): ?string
    {
        return $value === null || $value === '' ? null : mb_substr($value, 0, $length);
    }
}

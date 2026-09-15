<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Removes a user's browser sessions and API tokens. Database sessions make
 * this possible; with other session drivers only tokens can be removed.
 */
final class RevokeUserAccess
{
    public function all(User $user): void
    {
        $user->tokens()->delete();
        $this->sessions($user)?->delete();
    }

    /**
     * Keep only the session or token that made this request.
     */
    public function allExceptCurrent(User $user, Request $request): void
    {
        $current = $user->currentAccessToken();
        $tokens = $user->tokens();

        if ($current instanceof PersonalAccessToken) {
            $tokens->whereKeyNot($current->getKey());
        }

        $tokens->delete();

        $sessions = $this->sessions($user);

        if ($sessions !== null && $request->hasSession()) {
            $sessions->where('id', '!=', $request->session()->getId());
        }

        $sessions?->delete();
    }

    private function sessions(User $user): ?Builder
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getKey());
    }
}

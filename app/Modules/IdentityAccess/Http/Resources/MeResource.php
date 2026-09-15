<?php

namespace App\Modules\IdentityAccess\Http\Resources;

use App\Modules\IdentityAccess\Access\AccountAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in account. Only primary identities are listed, with phone
 * numbers and email addresses masked. Roles, memberships, contexts and
 * permissions come from server records (AccountAccess); an account without
 * any has empty lists and clients must handle that state.
 *
 * @mixin User
 */
final class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $token = $user->currentAccessToken();

        return [
            'id' => $user->id,
            'display_name' => $user->display_name,
            'locale' => $user->locale,
            'account' => [
                'status' => $user->status->value,
                'must_change_password' => $user->must_change_password,
                'password_changed_at' => $user->password_changed_at?->toIso8601String(),
                'temporary_password_expires_at' => $user->temporary_password_expires_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'identities' => $user->loadMissing('identities')->identities
                ->filter(fn (UserIdentity $identity) => $identity->is_primary)
                ->sortBy(fn (UserIdentity $identity) => $identity->type->value)
                ->values()
                ->map(fn (UserIdentity $identity) => [
                    'type' => $identity->type->value,
                    'value' => $identity->normalized()->masked(),
                    'masked' => $identity->normalized()->isMasked(),
                    'is_primary' => true,
                    'verified' => $identity->verified_at !== null,
                ])
                ->all(),
            ...app(AccountAccess::class)->describe($user),
            'authentication' => [
                'method' => $token instanceof PersonalAccessToken ? 'token' : 'session',
                'token_abilities' => $token instanceof PersonalAccessToken ? $token->abilities : null,
            ],
        ];
    }
}

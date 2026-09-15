<?php

namespace App\Modules\IdentityAccess\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A device token owned by the signed-in user. The token secret is never
 * included; it is only shown once when issued.
 *
 * @mixin PersonalAccessToken
 */
final class AccessTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PersonalAccessToken $token */
        $token = $this->resource;
        $current = $request->user()?->currentAccessToken();

        return [
            'id' => $token->getKey(),
            'name' => $token->name,
            'abilities' => $token->abilities,
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
            'is_current' => $current instanceof PersonalAccessToken && $current->getKey() === $token->getKey(),
        ];
    }
}

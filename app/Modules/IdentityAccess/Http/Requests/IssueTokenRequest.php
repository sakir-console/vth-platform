<?php

namespace App\Modules\IdentityAccess\Http\Requests;

use App\Modules\IdentityAccess\Enums\TokenAbility;
use Illuminate\Validation\Rule;

final class IssueTokenRequest extends StartSessionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'device_name' => ['required', 'string', 'max:100'],
            'abilities' => ['sometimes', 'array', 'max:'.count(TokenAbility::requestable())],
            'abilities.*' => ['string', 'distinct', Rule::in(array_map(fn (TokenAbility $ability) => $ability->value, TokenAbility::requestable()))],
        ];
    }

    public function deviceName(): string
    {
        return (string) $this->validated('device_name');
    }

    /**
     * @return list<TokenAbility>
     */
    public function requestedAbilities(): array
    {
        return array_map(fn (string $value) => TokenAbility::from($value), array_values((array) $this->validated('abilities', [])));
    }
}

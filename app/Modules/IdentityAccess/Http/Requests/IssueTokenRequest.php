<?php

namespace App\Modules\IdentityAccess\Http\Requests;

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
        ];
    }

    public function deviceName(): string
    {
        return (string) $this->validated('device_name');
    }
}

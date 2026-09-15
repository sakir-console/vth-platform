<?php

namespace App\Modules\IdentityAccess\Http\Requests;

use App\Modules\IdentityAccess\Enums\LoginMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Password sign-in. The password is not checked against the password policy
 * here: existing passwords are verified, not validated.
 */
class StartSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'login_mode' => ['nullable', 'string', Rule::enum(LoginMode::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'identifier' => __('auth.fields.identifier'),
            'password' => __('auth.fields.password'),
            'login_mode' => __('auth.fields.login_mode'),
            'device_name' => __('auth.fields.device_name'),
        ];
    }

    public function identifier(): string
    {
        return (string) $this->validated('identifier');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }

    public function loginMode(): ?LoginMode
    {
        $mode = $this->validated('login_mode');

        return is_string($mode) ? LoginMode::from($mode) : null;
    }
}

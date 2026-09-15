<?php

namespace App\Modules\IdentityAccess\Http\Requests;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => [...PasswordPolicy::rules($user), 'different:current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => __('auth.fields.current_password'),
            'password' => __('auth.fields.password'),
            'password_confirmation' => __('auth.fields.password_confirmation'),
        ];
    }
}

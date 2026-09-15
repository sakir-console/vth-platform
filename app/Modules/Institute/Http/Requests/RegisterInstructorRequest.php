<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Rules\PasswordPolicy;
use App\Modules\Institute\Http\Requests\Concerns\InstructorApplicationInput;
use App\Modules\Institute\Http\Requests\Concerns\ParsesAccountIdentifiers;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New-visitor instructor registration: the person's own account (new
 * accounts only) and their application. Signed-in accounts are refused; they
 * apply with their existing account.
 */
final class RegisterInstructorRequest extends FormRequest
{
    use InstructorApplicationInput, ParsesAccountIdentifiers;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->user('sanctum') !== null) {
            throw new RefusedRequest(ApiErrorCode::AlreadyAuthenticated, 409);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status'),
            'display_name' => ['required', 'string', 'min:2', 'max:120'],
            ...$this->identifierRules(),
            'password' => PasswordPolicy::rules($this->transientAccount()),
            'locale' => ['sometimes', 'string', Rule::in(array_keys((array) config('vth.locales')))],
            ...$this->applicationRules(),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateIdentifierFormats($validator)];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...$this->applicationAttributes(),
            'display_name' => __('institutes.fields.display_name'),
            'phone' => __('institutes.fields.phone'),
            'email' => __('institutes.fields.email'),
            'password' => __('auth.fields.password'),
            'password_confirmation' => __('auth.fields.password_confirmation'),
            'locale' => __('auth.fields.locale'),
        ];
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}

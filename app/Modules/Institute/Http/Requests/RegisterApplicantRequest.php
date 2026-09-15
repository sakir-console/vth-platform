<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\IdentityAccess\Rules\PasswordPolicy;
use App\Modules\Institute\Support\ApplicationFields;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New-visitor registration: the person's own sign-in details (for new
 * accounts only) and any institute fields for the draft. Signed-in accounts
 * are refused; they create applications with their existing account.
 */
final class RegisterApplicantRequest extends FormRequest
{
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
            'display_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:254'],
            'password' => PasswordPolicy::rules($this->transientAccount()),
            'locale' => ['sometimes', 'string', Rule::in(array_keys((array) config('vth.locales')))],
            ...ApplicationFields::rules(),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
                $value = $this->input($field);

                if (is_string($value) && $value !== '' && $this->parse($type, $value) === null && ! $validator->errors()->has($field)) {
                    $validator->errors()->add($field, __('auth.identifier.invalid_'.$type->value));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...ApplicationFields::attributes(),
            'display_name' => __('institutes.fields.display_name'),
            'phone' => __('institutes.fields.phone'),
            'email' => __('institutes.fields.email'),
            'password' => __('auth.fields.password'),
            'password_confirmation' => __('auth.fields.password_confirmation'),
            'locale' => __('auth.fields.locale'),
        ];
    }

    public function displayName(): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $this->validated('display_name')));
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }

    public function locale(): string
    {
        return (string) ($this->validated('locale') ?? app()->getLocale());
    }

    /**
     * @return list<NormalizedIdentifier>
     */
    public function identifiers(): array
    {
        $identifiers = [];

        foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
            $value = $this->input($field);
            $identifier = is_string($value) && $value !== '' ? $this->parse($type, $value) : null;

            if ($identifier !== null) {
                $identifiers[] = $identifier;
            }
        }

        return $identifiers;
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return ApplicationFields::normalize($this->safe()->only(ApplicationFields::ALL));
    }

    private function parse(IdentityType $type, string $value): ?NormalizedIdentifier
    {
        try {
            return $type === IdentityType::Phone ? (new IdentifierNormalizer)->phone($value) : (new IdentifierNormalizer)->email($value);
        } catch (InvalidIdentifier) {
            return null;
        }
    }

    /**
     * An unsaved account carrying the submitted identifiers, so the password
     * policy can refuse passwords that repeat them.
     */
    private function transientAccount(): User
    {
        $user = new User;
        $user->setRelation('identities', new Collection(array_map(
            fn (NormalizedIdentifier $identifier) => (new UserIdentity)->forceFill(['type' => $identifier->type, 'identifier' => $identifier->value]),
            $this->identifiers(),
        )));

        return $user;
    }
}

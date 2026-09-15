<?php

namespace App\Modules\Institute\Http\Requests\Concerns;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Validator;

/**
 * Sign-in identifiers (a Bangladesh mobile number and/or an email) for a
 * new account. Uniqueness is enforced by the database when the account is
 * created, so an existing account is never looked up, attached or changed
 * here.
 */
trait ParsesAccountIdentifiers
{
    /**
     * @return array<string, list<string>>
     */
    protected function identifierRules(): array
    {
        return [
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32'],
            'email' => ['nullable', 'required_without:phone', 'string', 'max:254'],
        ];
    }

    protected function validateIdentifierFormats(Validator $validator): void
    {
        foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
            $value = $this->input($field);

            if (is_string($value) && $value !== '' && $this->parseIdentifier($type, $value) === null && ! $validator->errors()->has($field)) {
                $validator->errors()->add($field, __('auth.identifier.invalid_'.$type->value));
            }
        }
    }

    /**
     * @return list<NormalizedIdentifier>
     */
    public function identifiers(): array
    {
        $identifiers = [];

        foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
            $value = $this->input($field);
            $identifier = is_string($value) && $value !== '' ? $this->parseIdentifier($type, $value) : null;

            if ($identifier !== null) {
                $identifiers[] = $identifier;
            }
        }

        return $identifiers;
    }

    public function displayName(): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $this->validated('display_name')));
    }

    public function locale(): string
    {
        return (string) ($this->validated('locale') ?? app()->getLocale());
    }

    /**
     * An unsaved account carrying the submitted identifiers, so the password
     * policy can refuse passwords that repeat them.
     */
    protected function transientAccount(): User
    {
        $user = new User;
        $user->setRelation('identities', new Collection(array_map(
            fn (NormalizedIdentifier $identifier) => (new UserIdentity)->forceFill(['type' => $identifier->type, 'identifier' => $identifier->value]),
            $this->identifiers(),
        )));

        return $user;
    }

    private function parseIdentifier(IdentityType $type, string $value): ?NormalizedIdentifier
    {
        try {
            return $type === IdentityType::Phone ? (new IdentifierNormalizer)->phone($value) : (new IdentifierNormalizer)->email($value);
        } catch (InvalidIdentifier) {
            return null;
        }
    }
}

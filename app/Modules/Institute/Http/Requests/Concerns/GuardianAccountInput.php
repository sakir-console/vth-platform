<?php

namespace App\Modules\Institute\Http\Requests\Concerns;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\Institute\Enums\GuardianRelationship;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A guardian's name, mobile number (required), optional email and
 * relationship, supplied by an Institute Admin under "guardian". The
 * identifiers only select a new or an existing account; they never change an
 * existing one.
 */
trait GuardianAccountInput
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function guardianRules(bool $required): array
    {
        $presence = $required ? 'required' : 'required_with:guardian';

        return [
            'guardian' => [$required ? 'required' : 'nullable', 'array:display_name,phone,email,relationship'],
            'guardian.display_name' => [$presence, 'string', 'min:2', 'max:120'],
            'guardian.phone' => [$presence, 'string', 'max:32'],
            'guardian.email' => ['nullable', 'string', 'max:254'],
            'guardian.relationship' => [$presence, 'string', Rule::enum(GuardianRelationship::class)],
        ];
    }

    protected function validateGuardianIdentifiers(Validator $validator): void
    {
        foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
            $value = $this->input("guardian.{$field}");

            if (is_string($value) && $value !== '' && $this->parseGuardianIdentifier($type, $value) === null && ! $validator->errors()->has("guardian.{$field}")) {
                $validator->errors()->add("guardian.{$field}", __('auth.identifier.invalid_'.$type->value));
            }
        }
    }

    /**
     * @return array{display_name: string, identifiers: list<NormalizedIdentifier>, relationship: string}|null
     */
    public function guardian(): ?array
    {
        if (! is_array($this->validated('guardian'))) {
            return null;
        }

        $identifiers = [];

        foreach (['phone' => IdentityType::Phone, 'email' => IdentityType::Email] as $field => $type) {
            $value = $this->validated("guardian.{$field}");
            $identifier = is_string($value) && $value !== '' ? $this->parseGuardianIdentifier($type, $value) : null;

            if ($identifier !== null) {
                $identifiers[] = $identifier;
            }
        }

        return [
            'display_name' => trim((string) preg_replace('/\s+/u', ' ', (string) $this->validated('guardian.display_name'))),
            'identifiers' => $identifiers,
            'relationship' => (string) $this->validated('guardian.relationship'),
        ];
    }

    private function parseGuardianIdentifier(IdentityType $type, string $value): ?NormalizedIdentifier
    {
        try {
            return $type === IdentityType::Phone ? (new IdentifierNormalizer)->phone($value) : (new IdentifierNormalizer)->email($value);
        } catch (InvalidIdentifier) {
            return null;
        }
    }
}

<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\Institute\Enums\GuardianRelationship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A guardian asks to be linked to a student username at an institute. Only
 * the username format is checked here; whether it exists is never revealed.
 */
final class StoreGuardianLinkRequest extends FormRequest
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
            ...ProhibitedInput::rules('status', 'student_user_id', 'is_primary', 'verified_at', 'verified_by_user_id'),
            'requested_institute_id' => ['required', 'string', 'ulid'],
            'student_username' => ['required', 'string', 'max:64'],
            'relationship' => ['required', 'string', Rule::enum(GuardianRelationship::class)],
            'declaration_accepted' => ['accepted'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('student_username') && $this->normalizedUsername() === null) {
                $validator->errors()->add('student_username', __('guardians.validation.username_format'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'requested_institute_id' => __('guardians.fields.requested_institute_id'),
            'student_username' => __('guardians.fields.student_username'),
            'relationship' => __('guardians.fields.relationship'),
            'declaration_accepted' => __('guardians.fields.declaration_accepted'),
        ];
    }

    public function instituteId(): string
    {
        return strtolower((string) $this->validated('requested_institute_id'));
    }

    public function username(): string
    {
        return (string) $this->normalizedUsername();
    }

    public function relationship(): string
    {
        return (string) $this->validated('relationship');
    }

    private function normalizedUsername(): ?string
    {
        $value = $this->input('student_username');

        try {
            return is_string($value) ? (new IdentifierNormalizer)->username($value)->value : null;
        } catch (InvalidIdentifier) {
            return null;
        }
    }
}

<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Http\Requests\Concerns\ProhibitsWriteKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;

/**
 * S3, S5: the child starts or hands in their own attempt (spec §4.5,
 * §7.4). `institute.assessments.take`; the body is `request_key` only (a
 * UUID, lower-cased); every other key answers 422 `prohibited`.
 */
class StudentAssessmentCommandRequest extends FormRequest
{
    use AuthorizesPhase5Access;
    use ProhibitsWriteKeys;

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsTake);
    }

    protected function prepareForValidation(): void
    {
        $key = $this->input('request_key');

        if (is_string($key)) {
            $this->merge(['request_key' => strtolower(trim($key))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->prohibitedKeys(),
            'request_key' => ['required', 'string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['request_key' => (string) __('assessment.fields.request_key')];
    }

    /**
     * @return list<string>
     */
    protected function bodyKeys(): array
    {
        return ['request_key'];
    }

    public function requestKey(): string
    {
        return strtolower((string) $this->validated('request_key'));
    }
}

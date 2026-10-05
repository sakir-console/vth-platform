<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * O2: the Institute Admin's oversight of class checks (spec §4.2, §7.4):
 * `institute.assessments.oversee`, then `institute.academic_structure.view`.
 * Query keys: `page` ≥ 1 and `per_page` 1–50 only (no status filter, no
 * sort); any other key answers 422 `prohibited`.
 */
final class AssessmentOversightRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    private const KEYS = ['page', 'per_page'];

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsOversee, PermissionKey::InstituteAcademicStructureView);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return $this->queryKeyChecks();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['page' => (string) __('analytics.fields.page'), 'per_page' => (string) __('analytics.fields.per_page')];
    }

    /**
     * @return list<string>
     */
    protected function allowedQueryKeys(): array
    {
        return self::KEYS;
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}

<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * T5: the teacher's class checks of one assignment, newest first (spec
 * §7.2, §7.4). `institute.assessments.manage`, then
 * `institute.assigned_classes.view`. Query keys: `status` (a filter of the
 * teacher's own checks), `page` ≥ 1, `per_page` 1–50; any other key
 * answers 422 `prohibited`.
 */
final class TeacherAssessmentListRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    private const KEYS = ['status', 'page', 'per_page'];

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssignedClassesView);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(['draft', 'published', 'closed', 'cancelled'])],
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
        $attributes = [];

        foreach (self::KEYS as $key) {
            $attributes[$key] = (string) __('assessment.fields.'.$key);
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    protected function allowedQueryKeys(): array
    {
        return self::KEYS;
    }

    public function status(): ?string
    {
        $status = $this->validated('status');

        return is_string($status) ? $status : null;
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

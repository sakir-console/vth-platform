<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Http\Requests\Concerns\ProhibitsWriteKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;

/**
 * T9–T11: publish, close or cancel a class check (spec §5.6, §6.1, §7.4).
 * `institute.assessments.manage`, then `institute.assigned_classes.view`.
 * The body is `version` only (the pinned version, ≥ 1); every other key
 * answers 422 `prohibited`.
 */
final class AssessmentTransitionRequest extends FormRequest
{
    use AuthorizesPhase5Access;
    use ProhibitsWriteKeys;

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
            ...$this->prohibitedKeys(),
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['version' => (string) __('assessment.fields.version')];
    }

    /**
     * @return list<string>
     */
    protected function bodyKeys(): array
    {
        return ['version'];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}

<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Enums\PrintCopy;
use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * T16: the printable question paper or answer key of a class check (spec
 * §5.6 Print, §7.4). No child data. `institute.assessments.manage`, then
 * `institute.assigned_classes.view`. The only query key is `copy`
 * (`questions` or `key`, required).
 */
final class PrintAssessmentRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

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
            'copy' => ['required', 'string', Rule::enum(PrintCopy::class)],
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
        return ['copy' => (string) __('assessment.fields.copy')];
    }

    /**
     * @return list<string>
     */
    protected function allowedQueryKeys(): array
    {
        return ['copy'];
    }

    public function copy(): PrintCopy
    {
        return PrintCopy::from((string) $this->validated('copy'));
    }
}

<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Http\Requests\Concerns\ProhibitsWriteKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * T6: a new draft class check of the assignment (spec §5.6 Create, §7.4).
 * `institute.assessments.manage`, then `institute.assigned_classes.view`.
 * The body is `create_key` (a UUID, lower-cased), `title` (plain text,
 * cleaned, 1–80 characters; the Action refuses a child's name, D-224) and
 * `delivery` (`in_app` or `paper`); every other key answers 422
 * `prohibited`.
 */
final class CreateAssessmentRequest extends FormRequest
{
    use AuthorizesPhase5Access;
    use CleansPlainTextInput {
        prepareForValidation as cleanPlainText;
    }
    use ProhibitsWriteKeys;

    private const BODY = ['create_key', 'title', 'delivery'];

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssignedClassesView);
    }

    protected function prepareForValidation(): void
    {
        $this->cleanPlainText();
        $key = $this->input('create_key');

        if (is_string($key)) {
            $this->merge(['create_key' => strtolower(trim($key))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->prohibitedKeys(),
            'create_key' => ['required', 'string', 'uuid'],
            'title' => ['required', 'string', 'min:1', 'max:'.(int) config('vth.assessment.title_max')],
            'delivery' => ['required', 'string', Rule::enum(AssessmentDelivery::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (self::BODY as $key) {
            $attributes[$key] = (string) __('assessment.fields.'.$key);
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['title'];
    }

    /**
     * @return list<string>
     */
    protected function bodyKeys(): array
    {
        return self::BODY;
    }

    public function createKey(): string
    {
        return (string) $this->validated('create_key');
    }

    public function title(): string
    {
        return (string) $this->validated('title');
    }

    public function delivery(): AssessmentDelivery
    {
        return AssessmentDelivery::from((string) $this->validated('delivery'));
    }
}

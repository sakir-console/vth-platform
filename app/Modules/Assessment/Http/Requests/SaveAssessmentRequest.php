<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Http\Requests\Concerns\ProhibitsWriteKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Localization\BengaliDigits;
use App\Support\Text\CleansPlainTextInput;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * T8: the whole draft of a class check (spec §5.6 Draft save, §7.4).
 * `institute.assessments.manage`, then `institute.assigned_classes.view`.
 * The body is `version` (the pinned version, ≥ 1), `title` and `delivery`
 * (as T6), `opens_on` and `closes_on` (nullable `Y-m-d` dates, Bengali
 * digits accepted) and `question_ids` (a present list of at most 20
 * distinct ULIDs, in item order); every other key answers 422
 * `prohibited`. The rules that need the database (the title guard, the
 * questions, the window) are the Action's.
 */
final class SaveAssessmentRequest extends FormRequest
{
    use AuthorizesPhase5Access;
    use CleansPlainTextInput {
        prepareForValidation as cleanPlainText;
    }
    use ProhibitsWriteKeys;

    private const BODY = ['version', 'title', 'delivery', 'opens_on', 'closes_on', 'question_ids'];

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssignedClassesView);
    }

    protected function prepareForValidation(): void
    {
        $this->cleanPlainText();

        foreach (['opens_on', 'closes_on'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim(BengaliDigits::toLatin($value));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->prohibitedKeys(),
            'version' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'min:1', 'max:'.(int) config('vth.assessment.title_max')],
            'delivery' => ['required', 'string', Rule::enum(AssessmentDelivery::class)],
            'opens_on' => ['present', 'nullable', 'string', 'date_format:Y-m-d'],
            'closes_on' => ['present', 'nullable', 'string', 'date_format:Y-m-d'],
            'question_ids' => ['present', 'array', $this->listRule(), 'max:'.(int) config('vth.assessment.items_max')],
            'question_ids.*' => ['string', 'ulid', 'distinct:ignore_case'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['question_ids.*' => (string) __('assessment.fields.question_ids')];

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

    /**
     * @return array{version: int, title: string, delivery: string, opens_on: string|null, closes_on: string|null, question_ids: list<string>}
     */
    public function draft(): array
    {
        $validated = $this->validated();

        return [
            'version' => (int) $validated['version'],
            'title' => (string) $validated['title'],
            'delivery' => (string) $validated['delivery'],
            'opens_on' => is_string($validated['opens_on'] ?? null) ? $validated['opens_on'] : null,
            'closes_on' => is_string($validated['closes_on'] ?? null) ? $validated['closes_on'] : null,
            'question_ids' => array_values(array_map(fn (mixed $id): string => strtolower((string) $id), (array) $validated['question_ids'])),
        ];
    }

    private function listRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value) || ! array_is_list($value)) {
                $fail((string) __('validation.list', ['attribute' => __('assessment.fields.question_ids')]));
            }
        };
    }
}

<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Http\Requests\Concerns\ProhibitsWriteKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * T15: one child's paper sheet of a paper check, saved whole (spec §5.6
 * Paper sheets, §7.4). Mark entry names a child, so it is served to the
 * signed-in browser only (D-233: an API token answers 403 auth.forbidden
 * first); then `institute.assessments.manage` and
 * `institute.assigned_classes.view`.
 *
 * The body is `version` (present: null for a new sheet, else the sheet's
 * version), `absent` (required boolean) and `marks` (required unless
 * absent, prohibited when absent): at most 20 objects of `item_id` (ULID)
 * and one of `option_letter` (A–D), `number` (an integer, or a string of at
 * most 7 characters, Bengali digits accepted) or `no_answer: true`. Every
 * other key, also inside a mark, answers 422 `prohibited`. Which answer an
 * item takes, and that every item is marked once, is the Action's.
 */
final class SavePaperSheetRequest extends FormRequest
{
    use AuthorizesPhase5Access;
    use ProhibitsWriteKeys;

    private const BODY = ['version', 'absent', 'marks'];

    private const MARK = ['item_id', 'option_letter', 'number', 'no_answer'];

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssignedClassesView, browserOnly: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $absent = in_array($this->input('absent'), [true, 1, '1'], true);
        $rules = [
            ...$this->prohibitedKeys(),
            'version' => ['present', 'nullable', 'integer', 'min:1'],
            'absent' => ['required', 'boolean'],
            'marks' => $absent
                ? ['prohibited']
                : ['required', 'array', $this->listRule(), 'max:'.(int) config('vth.assessment.items_max')],
            'marks.*' => ['array'],
            'marks.*.item_id' => ['required', 'string', 'ulid'],
            'marks.*.option_letter' => ['sometimes', 'nullable', 'string', Rule::in(['A', 'B', 'C', 'D'])],
            'marks.*.number' => ['sometimes', 'nullable', $this->numberRule()],
            'marks.*.no_answer' => ['sometimes', 'nullable', 'boolean'],
        ];

        foreach ($absent ? [] : (array) $this->input('marks', []) as $index => $mark) {
            foreach (is_array($mark) ? array_keys($mark) : [] as $key) {
                if (! in_array((string) $key, self::MARK, true)) {
                    $rules["marks.{$index}.{$key}"] = ['prohibited'];
                }
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach ([...self::BODY, ...self::MARK] as $key) {
            $attributes[$key] = (string) __('assessment.fields.'.$key);
        }

        foreach (self::MARK as $key) {
            $attributes['marks.*.'.$key] = (string) __('assessment.fields.'.$key);
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    protected function bodyKeys(): array
    {
        return self::BODY;
    }

    public function version(): ?int
    {
        $version = $this->validated('version');

        return $version === null ? null : (int) $version;
    }

    public function absent(): bool
    {
        return (bool) $this->validated('absent');
    }

    /**
     * The marks as sent, in order: each with the keys the client gave.
     *
     * @return list<array{item_id: string, option_letter?: string|null, number?: int|string|null, no_answer?: bool|null}>
     */
    public function marks(): array
    {
        if ($this->absent()) {
            return [];
        }

        return array_values(array_map(function (mixed $mark): array {
            $mark = (array) $mark;
            $mark['item_id'] = strtolower((string) ($mark['item_id'] ?? ''));

            return $mark;
        }, (array) $this->validated('marks', [])));
    }

    private function listRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value) || ! array_is_list($value)) {
                $fail((string) __('validation.list', ['attribute' => __('assessment.fields.marks')]));
            }
        };
    }

    private function numberRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && ! (is_string($value) && mb_strlen($value) <= 7)) {
                $fail((string) __('assessment.validation.number_format'));
            }
        };
    }
}

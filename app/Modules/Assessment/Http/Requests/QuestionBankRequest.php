<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * T4: one page of the teacher's question bank (spec §5.6, §7.4).
 * `institute.assessments.manage`, then `institute.assigned_classes.view`.
 * Query keys: `topic_lineage_id`, `learning_concept_id`,
 * `learning_misconception_id` (ULIDs), `type` (one of the five types),
 * `paper_only` (`0` or `1` only: the SPA sends `paper_only=1` or nothing,
 * and `true` or `yes` answer 422), `page` ≥ 1 and `per_page` 1–50; any
 * other key answers 422 `prohibited`.
 */
final class QuestionBankRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    private const KEYS = ['topic_lineage_id', 'learning_concept_id', 'learning_misconception_id', 'type', 'paper_only', 'page', 'per_page'];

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
            'topic_lineage_id' => ['sometimes', 'string', 'ulid'],
            'learning_concept_id' => ['sometimes', 'string', 'ulid'],
            'learning_misconception_id' => ['sometimes', 'string', 'ulid'],
            'type' => ['sometimes', 'string', Rule::in(QuestionBank::TYPES)],
            'paper_only' => ['sometimes', 'string', Rule::in(['0', '1'])],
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

    /**
     * @return array{topic_lineage_id: string|null, learning_concept_id: string|null, learning_misconception_id: string|null, type: string|null, paper_only: bool}
     */
    public function filters(): array
    {
        $validated = $this->validated();
        $id = fn (string $key): ?string => is_string($validated[$key] ?? null) ? strtolower((string) $validated[$key]) : null;

        return [
            'topic_lineage_id' => $id('topic_lineage_id'),
            'learning_concept_id' => $id('learning_concept_id'),
            'learning_misconception_id' => $id('learning_misconception_id'),
            'type' => is_string($validated['type'] ?? null) ? (string) $validated['type'] : null,
            'paper_only' => ($validated['paper_only'] ?? null) === '1',
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? config('vth.assessment.bank_per_page'));
    }
}

<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The concept registry of one subject, optionally filtered by a key
 * fragment (`q`).
 */
final class LearningConceptListRequest extends ListRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformCurriculumView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'subject_id' => ['required', 'string', 'ulid', Rule::exists('subjects', 'id')],
            'q' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'subject_id' => __('curriculum.fields.subject_id'),
            'q' => __('curriculum.fields.q'),
        ];
    }

    public function subjectId(): string
    {
        return strtolower((string) $this->validated('subject_id'));
    }

    public function search(): ?string
    {
        $term = trim((string) $this->validated('q'));

        return $term === '' ? null : $this->likeTerm($term);
    }
}

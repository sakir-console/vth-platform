<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Starts the curriculum of a catalog offering: an active level and an active
 * subject. Whether the level offers the subject is decided by the Action.
 */
final class StoreCurriculumRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformCurriculumAuthor->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_level_id' => ['required', 'string', 'ulid', Rule::exists('academic_levels', 'id')->where('status', 'active')],
            'subject_id' => ['required', 'string', 'ulid', Rule::exists('subjects', 'id')->where('status', 'active')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'academic_level_id' => __('curriculum.fields.academic_level_id'),
            'subject_id' => __('curriculum.fields.subject_id'),
        ];
    }

    public function levelId(): string
    {
        return strtolower((string) $this->validated('academic_level_id'));
    }

    public function subjectId(): string
    {
        return strtolower((string) $this->validated('subject_id'));
    }
}

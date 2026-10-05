<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * The Studio misconception catalogue (C1, spec §7.2, §7.4): readable with
 * `platform.curriculum.view` or `platform.content.view`. The query takes
 * exactly `curriculum_id` (required) and `curriculum_version_id` (an
 * optional selector of the shown version); any other key answers 422 with
 * the `prohibited` message at that key (the Phase 5 query allow-list,
 * implemented here because Content never uses the Assessment module).
 */
final class MisconceptionCatalogueRequest extends FormRequest
{
    /** The query keys C1 accepts. */
    public const QUERY_KEYS = ['curriculum_id', 'curriculum_version_id'];

    public function authorize(): bool
    {
        return Gate::any([PermissionKey::PlatformCurriculumView->value, PermissionKey::PlatformContentView->value]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'curriculum_id' => ['required', 'string', 'ulid'],
            'curriculum_version_id' => ['sometimes', 'nullable', 'string', 'ulid'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys($this->query->all()) as $key) {
                if (! in_array((string) $key, self::QUERY_KEYS, true)) {
                    $validator->errors()->add((string) $key, (string) __('validation.prohibited', ['attribute' => $validator->getDisplayableAttribute((string) $key)]));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'curriculum_id' => __('content.fields.curriculum_id'),
            'curriculum_version_id' => __('content.fields.curriculum_version_id'),
        ];
    }

    public function curriculumId(): string
    {
        return strtolower((string) $this->validated('curriculum_id'));
    }

    public function curriculumVersionId(): ?string
    {
        $id = $this->validated('curriculum_version_id');

        return is_string($id) ? strtolower($id) : null;
    }
}

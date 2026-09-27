<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The Studio list of lessons (spec §6.3 route 17): filtered by curriculum,
 * status (evaluated per lesson), kind, placement and a title fragment, and
 * ordered by last change or, for the review queue, by submission.
 */
final class ContentListRequest extends ListRequest
{
    public const STATUSES = ['any', 'published', 'open', 'draft', 'in_review', 'withdrawn'];

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'curriculum_id' => ['sometimes', 'nullable', 'string', 'ulid'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(self::STATUSES)],
            'kind' => ['sometimes', 'nullable', 'string', Rule::enum(ContentKind::class)],
            'anchor' => ['sometimes', 'nullable', 'string', Rule::enum(ContentAnchor::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['updated', 'submitted']), function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === 'submitted' && $this->input('status') !== 'in_review') {
                    $fail('content.validation.submitted_sort')->translate();
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'curriculum_id' => __('content.fields.curriculum_id'),
            'status' => __('content.fields.status'),
            'kind' => __('content.fields.kind'),
            'anchor' => __('content.fields.anchor'),
            'q' => __('content.fields.q'),
            'sort' => __('content.fields.sort'),
        ];
    }

    public function curriculumId(): ?string
    {
        $id = $this->validated('curriculum_id');

        return is_string($id) ? strtolower($id) : null;
    }

    public function status(): string
    {
        return (string) ($this->validated('status') ?? 'any');
    }

    public function kind(): ?ContentKind
    {
        $kind = $this->validated('kind');

        return is_string($kind) ? ContentKind::from($kind) : null;
    }

    public function anchor(): ?ContentAnchor
    {
        $anchor = $this->validated('anchor');

        return is_string($anchor) ? ContentAnchor::from($anchor) : null;
    }

    public function search(): ?string
    {
        $term = trim((string) $this->validated('q'));

        return $term === '' ? null : $this->likeTerm($term);
    }

    public function sortBySubmission(): bool
    {
        return $this->validated('sort') === 'submitted';
    }
}

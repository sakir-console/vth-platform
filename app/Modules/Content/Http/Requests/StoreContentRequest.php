<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Support\ContentDocument;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A new lesson or refresher with its first draft (spec §6.3 route 18). The
 * topic, exercise and concepts are checked against the curriculum's
 * current version by CreateContent.
 */
final class StoreContentRequest extends FormRequest
{
    use CleansPlainTextInput;

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentAuthor->value);
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['title.bn', 'title.en'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys(ContentDocument::PROHIBITED, ['prohibited']),
            'curriculum_id' => ['required', 'string', 'ulid', Rule::exists('curricula', 'id')],
            'kind' => ['required', 'string', Rule::enum(ContentKind::class)],
            'anchor' => ['required', 'string', Rule::enum(ContentAnchor::class)],
            'curriculum_topic_id' => ['nullable', 'string', 'ulid', 'required_if:anchor,topic', 'prohibited_if:anchor,concept'],
            'curriculum_exercise_id' => ['nullable', 'string', 'ulid', 'prohibited_if:anchor,concept'],
            'learning_concept_ids' => ['sometimes', 'list', 'max:'.config('vth.content.max_concepts'), 'required_if:anchor,concept'],
            'learning_concept_ids.*' => ['string', 'ulid', 'distinct:ignore_case'],
            'title' => ['required', 'array:bn,en'],
            'title.bn' => ['required', 'string', 'between:1,150'],
            'title.en' => ['nullable', 'string', 'between:1,150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'curriculum_id' => __('content.fields.curriculum_id'),
            'kind' => __('content.fields.kind'),
            'anchor' => __('content.fields.anchor'),
            'curriculum_topic_id' => __('content.fields.curriculum_topic_id'),
            'curriculum_exercise_id' => __('content.fields.curriculum_exercise_id'),
            'learning_concept_ids' => __('content.fields.learning_concept_ids'),
            'learning_concept_ids.*' => __('content.fields.learning_concept_ids'),
            'title' => __('content.fields.title'),
            'title.bn' => __('content.fields.title'),
            'title.en' => __('content.fields.title'),
        ];
    }

    public function curriculumId(): string
    {
        return strtolower((string) $this->validated('curriculum_id'));
    }

    public function kind(): ContentKind
    {
        return ContentKind::from((string) $this->validated('kind'));
    }

    public function anchor(): ContentAnchor
    {
        return ContentAnchor::from((string) $this->validated('anchor'));
    }

    public function topicId(): ?string
    {
        $id = $this->validated('curriculum_topic_id');

        return is_string($id) ? strtolower($id) : null;
    }

    public function exerciseId(): ?string
    {
        $id = $this->validated('curriculum_exercise_id');

        return is_string($id) ? strtolower($id) : null;
    }

    /**
     * @return list<string>
     */
    public function conceptIds(): array
    {
        return array_values(array_map(fn (mixed $id): string => strtolower((string) $id), (array) ($this->validated('learning_concept_ids') ?? [])));
    }

    /**
     * @return array{bn: string, en: string|null}
     */
    public function title(): array
    {
        $en = $this->validated('title.en');

        return ['bn' => (string) $this->validated('title.bn'), 'en' => is_string($en) ? $en : null];
    }
}

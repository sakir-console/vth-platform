<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Support\ContentDocument;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A new draft of a lesson (spec §6.3 route 19). A topic-anchored lesson
 * may name a topic of the current curriculum version; otherwise its topic
 * follows its lineage.
 */
final class StoreContentVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentAuthor->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys(ContentDocument::PROHIBITED, ['prohibited']),
            'curriculum_topic_id' => ['nullable', 'string', 'ulid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['curriculum_topic_id' => __('content.fields.curriculum_topic_id')];
    }

    public function topicId(): ?string
    {
        $id = $this->validated('curriculum_topic_id');

        return is_string($id) ? strtolower($id) : null;
    }
}

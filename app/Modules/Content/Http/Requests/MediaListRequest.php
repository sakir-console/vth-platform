<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Enums\MediaKind;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The stored media of the library, optionally filtered by kind and by a
 * label fragment (`q`).
 */
final class MediaListRequest extends ListRequest
{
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
            'kind' => ['sometimes', 'nullable', 'string', Rule::enum(MediaKind::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kind' => __('media.fields.kind'), 'q' => __('media.fields.q')];
    }

    public function kind(): ?MediaKind
    {
        $kind = $this->validated('kind');

        return is_string($kind) ? MediaKind::from($kind) : null;
    }

    public function search(): ?string
    {
        $term = trim((string) $this->validated('q'));

        return $term === '' ? null : $this->likeTerm($term);
    }
}

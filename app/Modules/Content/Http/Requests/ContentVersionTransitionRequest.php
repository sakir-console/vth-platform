<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Support\ContentDocument;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A lesson transition pinned to the version the client last read
 * (`version`): submit (the author's permission) or publish (the reviewer's).
 * Subclasses add their own fields and permission.
 */
class ContentVersionTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->permission()->value);
    }

    protected function permission(): PermissionKey
    {
        return str_ends_with((string) $this->route()?->getName(), '.publish')
            ? PermissionKey::PlatformContentReview
            : PermissionKey::PlatformContentAuthor;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys(ContentDocument::PROHIBITED, ['prohibited']),
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('content.fields.version'),
            'message' => __('content.fields.message'),
            'reason' => __('content.fields.reason'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}

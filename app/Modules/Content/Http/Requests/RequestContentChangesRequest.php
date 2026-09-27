<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * A reviewer sends a lesson version in review back to its author with a
 * message.
 */
final class RequestContentChangesRequest extends ContentVersionTransitionRequest
{
    protected function permission(): PermissionKey
    {
        return PermissionKey::PlatformContentReview;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'message' => ['required', 'string', 'between:10,2000'],
        ];
    }

    public function message(): string
    {
        return (string) $this->validated('message');
    }
}

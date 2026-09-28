<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;

/**
 * A reviewer sends a version in review back to its author with a message.
 */
final class RequestCurriculumChangesRequest extends CurriculumVersionPinRequest
{
    use CleansPlainTextInput;

    protected function permission(): PermissionKey
    {
        return PermissionKey::PlatformCurriculumReview;
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['message'];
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

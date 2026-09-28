<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;

/**
 * A reviewer takes a published lesson down, always with a reason.
 */
final class WithdrawContentVersionRequest extends ContentVersionTransitionRequest
{
    use CleansPlainTextInput;

    protected function permission(): PermissionKey
    {
        return PermissionKey::PlatformContentReview;
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['reason'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'reason' => ['required', 'string', 'between:10,2000'],
        ];
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}

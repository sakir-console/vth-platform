<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * A reviewer takes a published lesson down, always with a reason.
 */
final class WithdrawContentVersionRequest extends ContentVersionTransitionRequest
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
            'reason' => ['required', 'string', 'between:10,2000'],
        ];
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}

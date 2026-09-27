<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Support\Facades\Gate;

/**
 * Discards a lesson draft or a version in review. Authors and reviewers may
 * ask; whether a reason is required depends on the stored author and
 * status, so the Action decides it (spec §5.1 "Discard").
 */
final class DiscardContentVersionRequest extends ContentVersionTransitionRequest
{
    public function authorize(): bool
    {
        return Gate::any([PermissionKey::PlatformContentAuthor->value, PermissionKey::PlatformContentReview->value]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'reason' => ['nullable', 'string', 'between:10,2000'],
        ];
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return $reason === null ? null : (string) $reason;
    }
}

<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Verify, reject, revoke or make primary. Rejecting and revoking need a reason
 * the guardian will see.
 */
final class GuardianLinkDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteGuardianLinksDecide);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reason = in_array($this->decision(), ['rejectLink', 'revokeLink'], true);

        return [
            ...ProhibitedInput::rules('status', 'student_user_id', 'is_primary'),
            'version' => ['required', 'integer', 'min:1'],
            'reason' => $reason ? ['required', 'string', 'min:10', 'max:500'] : ['prohibited'],
            'internal_note' => $reason ? ['nullable', 'string', 'max:2000'] : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('guardians.fields.version'),
            'reason' => __('guardians.fields.reason'),
            'internal_note' => __('guardians.fields.internal_note'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }

    public function internalNote(): ?string
    {
        $note = trim((string) $this->validated('internal_note'));

        return $note === '' ? null : $note;
    }

    private function decision(): string
    {
        return (string) $this->route()?->getActionMethod();
    }
}

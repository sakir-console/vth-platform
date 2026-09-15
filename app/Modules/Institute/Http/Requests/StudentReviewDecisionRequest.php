<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Request information, approve or reject a student application. The
 * institute permission is checked before validation and again inside the
 * action's transaction.
 */
final class StudentReviewDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize($this->decision() === 'requestInformation'
            ? PermissionKey::InstituteStudentApplicationsRequestInformation
            : PermissionKey::InstituteStudentApplicationsDecide);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status'),
            'version' => ['required', 'integer', 'min:1'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            ...match ($this->decision()) {
                'requestInformation' => ['message' => ['required', 'string', 'min:10', 'max:2000']],
                'reject' => ['reason' => ['required', 'string', 'min:10', 'max:2000']],
                default => ['applicant_note' => ['nullable', 'string', 'max:2000']],
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('guardians.fields.version'),
            'internal_note' => __('guardians.fields.internal_note'),
            'message' => __('guardians.fields.message'),
            'reason' => __('guardians.fields.reason'),
            'applicant_note' => __('guardians.fields.applicant_note'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function visibleNote(): ?string
    {
        return $this->text(match ($this->decision()) {
            'requestInformation' => 'message',
            'reject' => 'reason',
            default => 'applicant_note',
        });
    }

    public function internalNote(): ?string
    {
        return $this->text('internal_note');
    }

    private function decision(): string
    {
        return (string) $this->route()?->getActionMethod();
    }

    private function text(string $field): ?string
    {
        $value = trim((string) $this->validated($field));

        return $value === '' ? null : $value;
    }
}

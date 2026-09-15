<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Request information, approve or reject an instructor application. The
 * institute permission from the signed-in user's own membership is checked
 * before the input is validated, and again inside the action's transaction.
 */
final class InstructorReviewDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize($this->permission());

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
            // Internal notes are for reviewers who may decide; delegated instructors can neither read nor write them.
            'internal_note' => app(CurrentInstitute::class)->can(PermissionKey::InstituteInstructorApplicationsDecide)
                ? ['nullable', 'string', 'max:2000']
                : ['prohibited'],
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
            'version' => __('instructors.fields.version'),
            'internal_note' => __('instructors.fields.internal_note'),
            'message' => __('instructors.fields.message'),
            'reason' => __('instructors.fields.reason'),
            'applicant_note' => __('instructors.fields.applicant_note'),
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

    private function permission(): PermissionKey
    {
        return $this->decision() === 'requestInformation'
            ? PermissionKey::InstituteInstructorApplicationsRequestInformation
            : PermissionKey::InstituteInstructorApplicationsDecide;
    }

    private function text(string $field): ?string
    {
        $value = trim((string) $this->validated($field));

        return $value === '' ? null : $value;
    }
}

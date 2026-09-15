<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Request information, approve or reject. The permission is checked before
 * the input is validated.
 */
final class ReviewDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->permission()->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
            'version' => __('institutes.fields.version'),
            'internal_note' => __('institutes.fields.internal_note'),
            'message' => __('institutes.fields.message'),
            'reason' => __('institutes.fields.reason'),
            'applicant_note' => __('institutes.fields.applicant_note'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    /**
     * The applicant-visible text: the requested information, the rejection
     * reason or the optional approval note.
     */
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
            ? PermissionKey::PlatformApplicationsRequestInformation
            : PermissionKey::PlatformApplicationsDecide;
    }

    private function text(string $field): ?string
    {
        $value = trim((string) $this->validated($field));

        return $value === '' ? null : $value;
    }
}

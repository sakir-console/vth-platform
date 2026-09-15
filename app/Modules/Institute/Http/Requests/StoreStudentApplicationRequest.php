<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Enums\GuardianRelationship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A signed-in account applies to enrol a child. Only the child's display
 * name and the relationship are collected. submission_key (a UUID the client
 * creates per form) makes an accidental repeat return the same application.
 */
final class StoreStudentApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status', 'password', 'student_user_id', 'username'),
            'requested_institute_id' => ['required', 'string', 'ulid'],
            'student_display_name' => ['required', 'string', 'min:2', 'max:120'],
            'relationship' => ['required', 'string', Rule::enum(GuardianRelationship::class)],
            'applicant_message' => ['nullable', 'string', 'max:1000'],
            'declaration_accepted' => ['accepted'],
            'submission_key' => ['required', 'string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_map(fn (string $field) => __("guardians.fields.{$field}"), array_combine(
            $fields = ['requested_institute_id', 'student_display_name', 'relationship', 'applicant_message', 'declaration_accepted', 'submission_key'],
            $fields,
        ));
    }

    public function instituteId(): string
    {
        return strtolower((string) $this->validated('requested_institute_id'));
    }

    public function submissionKey(): string
    {
        return strtolower((string) $this->validated('submission_key'));
    }

    /**
     * @return array{student_display_name: string, relationship: string, applicant_message: ?string}
     */
    public function values(): array
    {
        $message = trim((string) $this->validated('applicant_message'));

        return [
            'student_display_name' => trim((string) preg_replace('/\s+/u', ' ', (string) $this->validated('student_display_name'))),
            'relationship' => (string) $this->validated('relationship'),
            'applicant_message' => $message === '' ? null : $message,
        ];
    }
}

<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Enums\GuardianRelationship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ResubmitStudentApplicationRequest extends FormRequest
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
            ...ProhibitedInput::rules('status', 'requested_institute_id', 'password'),
            'version' => ['required', 'integer', 'min:1'],
            'response_note' => ['required', 'string', 'min:10', 'max:2000'],
            'student_display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'relationship' => ['sometimes', 'string', Rule::enum(GuardianRelationship::class)],
            'declaration_accepted' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('guardians.fields.version'),
            'response_note' => __('guardians.fields.response_note'),
            'student_display_name' => __('guardians.fields.student_display_name'),
            'relationship' => __('guardians.fields.relationship'),
            'declaration_accepted' => __('guardians.fields.declaration_accepted'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function responseNote(): string
    {
        return trim((string) $this->validated('response_note'));
    }

    /**
     * @return array{student_display_name?: string, relationship?: string}
     */
    public function values(): array
    {
        $values = [];

        if ($this->has('student_display_name')) {
            $values['student_display_name'] = trim((string) preg_replace('/\s+/u', ' ', (string) $this->validated('student_display_name')));
        }

        if ($this->has('relationship')) {
            $values['relationship'] = (string) $this->validated('relationship');
        }

        return $values;
    }
}

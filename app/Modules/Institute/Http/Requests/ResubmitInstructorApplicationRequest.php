<?php

namespace App\Modules\Institute\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ResubmitInstructorApplicationRequest extends FormRequest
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
            ...ProhibitedInput::rules('status', 'requested_institute_id'),
            'version' => ['required', 'integer', 'min:1'],
            'response_note' => ['required', 'string', 'min:10', 'max:2000'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'declaration_accepted' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('instructors.fields.version'),
            'response_note' => __('instructors.fields.response_note'),
            'designation' => __('instructors.fields.designation'),
            'declaration_accepted' => __('instructors.fields.declaration_accepted'),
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
     * @return array{designation?: ?string}
     */
    public function values(): array
    {
        if (! $this->has('designation')) {
            return [];
        }

        $designation = trim((string) $this->validated('designation'));

        return ['designation' => $designation === '' ? null : $designation];
    }
}

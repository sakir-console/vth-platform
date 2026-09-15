<?php

namespace App\Modules\Institute\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SubmitApplicationRequest extends FormRequest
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
            'version' => ['required', 'integer', 'min:1'],
            'declaration_accepted' => ['accepted'],
            'response_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('institutes.fields.version'),
            'declaration_accepted' => __('institutes.fields.declaration_accepted'),
            'response_note' => __('institutes.fields.response_note'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function responseNote(): ?string
    {
        $note = trim((string) $this->validated('response_note'));

        return $note === '' ? null : $note;
    }
}

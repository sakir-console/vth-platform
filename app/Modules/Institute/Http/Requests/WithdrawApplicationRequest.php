<?php

namespace App\Modules\Institute\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class WithdrawApplicationRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['version' => __('institutes.fields.version'), 'reason' => __('institutes.fields.reason')];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason === '' ? null : $reason;
    }
}

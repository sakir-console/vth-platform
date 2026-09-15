<?php

namespace App\Modules\Institute\Http\Requests;

/**
 * Partial update of institute fields, pinned to the version the client last
 * read.
 */
final class UpdateApplicationRequest extends ApplicationFieldsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'version' => ['required', 'integer', 'min:1']];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}

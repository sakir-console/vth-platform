<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * The same fields as creation, pinned to the session version.
 */
final class UpdateAcademicSessionRequest extends StoreAcademicSessionRequest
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

<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Closing ends every enrollment and assignment of the session and cannot be
 * undone, so the client must confirm explicitly.
 */
final class CloseAcademicSessionRequest extends StructureVersionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'confirm' => ['accepted']];
    }
}

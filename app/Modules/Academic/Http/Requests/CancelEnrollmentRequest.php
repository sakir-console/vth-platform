<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Cancels a planned enrollment, pinned to its version.
 */
final class CancelEnrollmentRequest extends EnrollmentWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->serverFields(),
            'status' => ['prohibited'],
            'membership_id' => ['prohibited'],
            'class_section_id' => ['prohibited'],
            'roll_number' => ['prohibited'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}

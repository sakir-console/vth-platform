<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Sets or clears (null) the roll number of a planned or active enrollment.
 */
final class UpdateEnrollmentRollRequest extends EnrollmentWriteRequest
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
            'roll_number' => ['present', 'nullable', 'string', 'max:16'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}

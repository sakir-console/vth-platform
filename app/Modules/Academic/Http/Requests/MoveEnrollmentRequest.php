<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Moves a planned or active enrollment to another section of the same session.
 */
final class MoveEnrollmentRequest extends EnrollmentWriteRequest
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
            'class_section_id' => ['required', 'string', 'ulid'],
            'roll_number' => ['sometimes', 'nullable', 'string', 'max:16'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function sectionId(): string
    {
        return strtolower((string) $this->validated('class_section_id'));
    }
}

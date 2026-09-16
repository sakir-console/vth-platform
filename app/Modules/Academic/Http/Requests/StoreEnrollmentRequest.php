<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Enrolls an existing Student member of the institute into a section. The
 * status (planned or active) follows the session; it is never sent.
 */
final class StoreEnrollmentRequest extends EnrollmentWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->serverFields(),
            'status' => ['prohibited'],
            'version' => ['prohibited'],
            'membership_id' => ['required', 'string', 'ulid'],
            'class_section_id' => ['required', 'string', 'ulid'],
            'roll_number' => ['sometimes', 'nullable', 'string', 'max:16'],
        ];
    }

    public function membershipId(): string
    {
        return strtolower((string) $this->validated('membership_id'));
    }

    public function sectionId(): string
    {
        return strtolower((string) $this->validated('class_section_id'));
    }
}

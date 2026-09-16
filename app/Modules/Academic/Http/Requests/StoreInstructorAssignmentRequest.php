<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Puts an active Instructor member in charge of one subject of one section;
 * both must belong to the same class of the same session.
 */
final class StoreInstructorAssignmentRequest extends InstructorAssignmentWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->serverFields(),
            'version' => ['prohibited'],
            'membership_id' => ['required', 'string', 'ulid'],
            'class_section_id' => ['required', 'string', 'ulid'],
            'class_subject_id' => ['required', 'string', 'ulid'],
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

    public function classSubjectId(): string
    {
        return strtolower((string) $this->validated('class_subject_id'));
    }
}

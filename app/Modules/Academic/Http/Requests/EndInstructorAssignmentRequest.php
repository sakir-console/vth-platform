<?php

namespace App\Modules\Academic\Http\Requests;

/**
 * Ends an active assignment (reason optional) or cancels a planned one,
 * pinned to the version.
 */
final class EndInstructorAssignmentRequest extends InstructorAssignmentWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->serverFields(),
            'membership_id' => ['prohibited'],
            'class_section_id' => ['prohibited'],
            'class_subject_id' => ['prohibited'],
            'reason' => $this->routeIs('*.cancel') ? ['prohibited'] : ['sometimes', 'nullable', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) ? trim($reason) : null;
    }
}

<?php

namespace App\Modules\Institute\Http\Requests\Concerns;

/**
 * The institute a person applies to and their professional details. The
 * requested institute is validated again under lock by the action and is
 * never used as an access context.
 */
trait InstructorApplicationInput
{
    /**
     * @return array<string, list<string>>
     */
    protected function applicationRules(): array
    {
        return [
            'requested_institute_id' => ['required', 'string', 'ulid'],
            'designation' => ['nullable', 'string', 'max:120'],
            'applicant_message' => ['nullable', 'string', 'max:1000'],
            'declaration_accepted' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function applicationAttributes(): array
    {
        return [
            'requested_institute_id' => __('instructors.fields.requested_institute_id'),
            'designation' => __('instructors.fields.designation'),
            'applicant_message' => __('instructors.fields.applicant_message'),
            'declaration_accepted' => __('instructors.fields.declaration_accepted'),
        ];
    }

    public function instituteId(): string
    {
        return strtolower((string) $this->validated('requested_institute_id'));
    }

    /**
     * @return array{designation: ?string, applicant_message: ?string}
     */
    public function values(): array
    {
        return [
            'designation' => $this->optionalText('designation'),
            'applicant_message' => $this->optionalText('applicant_message'),
        ];
    }

    private function optionalText(string $field): ?string
    {
        $value = trim((string) $this->validated($field));

        return $value === '' ? null : $value;
    }
}

<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * L11: start the foundation walk of one concept of the class subject's
 * current curriculum version. The class subject comes from the path.
 */
final class StartRemediationRequest extends LearnerWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'learning_concept_id' => ['required', 'string', 'ulid'],
        ];
    }

    public function conceptId(): string
    {
        return strtolower((string) $this->validated('learning_concept_id'));
    }
}

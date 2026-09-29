<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * L5: start or resume the next-day refresher of one concept of the class
 * subject's current curriculum version.
 */
final class StartReviewRunRequest extends LearnerWriteRequest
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

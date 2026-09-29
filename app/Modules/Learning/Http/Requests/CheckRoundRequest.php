<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * L8: "Got it? Then show me": the round the client expects to open (1 or 2).
 */
final class CheckRoundRequest extends LearnerWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'round_number' => ['required', 'integer', 'between:1,2'],
        ];
    }

    public function roundNumber(): int
    {
        return (int) $this->validated('round_number');
    }
}

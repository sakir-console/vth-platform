<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\Academic\Enums\EnrollmentStatus;
use Illuminate\Validation\Rule;

/**
 * Ends an active enrollment as withdrawn or transferred_out with a reason.
 * A transfer is only recorded; no membership is created elsewhere.
 */
final class EndEnrollmentRequest extends EnrollmentWriteRequest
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
            'roll_number' => ['prohibited'],
            'status' => ['required', 'string', Rule::in([EnrollmentStatus::Withdrawn->value, EnrollmentStatus::TransferredOut->value])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function status(): EnrollmentStatus
    {
        return EnrollmentStatus::from((string) $this->validated('status'));
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}

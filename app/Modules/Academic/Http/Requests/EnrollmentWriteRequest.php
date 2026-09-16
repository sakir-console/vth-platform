<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\Academic\Support\RollNumber;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Enrollment writes need institute.enrollments.manage. A supplied roll
 * number is normalised (RollNumber) before validation; server-owned fields
 * are refused.
 */
abstract class EnrollmentWriteRequest extends FormRequest
{
    private const SERVER_FIELDS = [
        'institute_id', 'academic_session_id', 'session_class_id', 'student_user_id',
        'activated_at', 'ended_at', 'ended_by_user_id', 'previous_enrollment_id', 'created_by_user_id',
    ];

    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteEnrollmentsManage);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('roll_number')) {
            $this->merge(['roll_number' => RollNumber::normalize($this->input('roll_number'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function serverFields(): array
    {
        return array_fill_keys(self::SERVER_FIELDS, ['prohibited']);
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $roll = $this->input('roll_number');

            if (is_string($roll) && ! $validator->errors()->has('roll_number') && ! RollNumber::isValid($roll)) {
                $validator->errors()->add('roll_number', __('academics.validation.roll_number_format'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'membership_id' => __('academics.fields.membership_id'),
            'class_section_id' => __('academics.fields.class_section_id'),
            'roll_number' => __('academics.fields.roll_number'),
            'status' => __('academics.fields.status'),
            'reason' => __('academics.fields.reason'),
            'version' => __('academics.fields.version'),
        ];
    }

    public function roll(): ?string
    {
        $roll = $this->validated('roll_number');

        return is_string($roll) ? $roll : null;
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}

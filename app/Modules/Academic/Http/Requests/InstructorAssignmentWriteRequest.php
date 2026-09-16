<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Assignment writes need institute.instructor_assignments.manage;
 * server-owned fields are refused.
 */
abstract class InstructorAssignmentWriteRequest extends FormRequest
{
    private const SERVER_FIELDS = [
        'institute_id', 'academic_session_id', 'session_class_id', 'instructor_user_id',
        'status', 'activated_at', 'ended_at', 'ended_by_user_id', 'assigned_by_user_id',
    ];

    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteInstructorAssignmentsManage);

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    protected function serverFields(): array
    {
        return array_fill_keys(self::SERVER_FIELDS, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'membership_id' => __('academics.fields.membership_id'),
            'class_section_id' => __('academics.fields.class_section_id'),
            'class_subject_id' => __('academics.fields.class_subject_id'),
            'reason' => __('academics.fields.reason'),
            'version' => __('academics.fields.version'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}

<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Replacing a temporary password needs its own permission (account creation
 * is not reset authority) and the admin's own password.
 */
final class ReissueTemporaryPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $context = app(CurrentInstitute::class);

        // The action re-checks the permission that matches the target's role.
        $context->authorizeAny(PermissionKey::InstituteInstructorCredentialsReissue, PermissionKey::InstituteStudentCredentialsReissue);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('password', 'password_confirmation', 'temporary_password'),
            'current_password' => ['required', 'string', 'max:1024'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['current_password' => __('instructors.fields.current_password')];
    }

    public function currentPassword(): string
    {
        return (string) $this->validated('current_password');
    }
}

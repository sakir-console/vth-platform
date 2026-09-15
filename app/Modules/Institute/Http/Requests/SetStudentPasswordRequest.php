<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Rules\PasswordPolicy;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The applying guardian sets the child's first password, confirming their own
 * current password. The password policy also refuses the child's username.
 */
final class SetStudentPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $guardian */
        $guardian = $this->user();
        $student = StudentApplication::query()
            ->whereKey((string) $this->route('application'))
            ->where('applicant_user_id', $guardian->id)
            ->with('student.identities')
            ->first()?->student;

        return [
            ...ProhibitedInput::rules('student_user_id', 'username'),
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => PasswordPolicy::rules($student),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => __('guardians.fields.current_password'),
            'password' => __('guardians.fields.password'),
            'password_confirmation' => __('guardians.fields.password_confirmation'),
        ];
    }

    public function currentPassword(): string
    {
        return (string) $this->validated('current_password');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}

<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Grant or revoke delegable Instructor permissions. `changes` maps only the
 * permissions to change to true (grant) or false (revoke); unlisted
 * permissions, including saved grants of disabled features, stay untouched.
 */
final class UpdateMemberPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteInstructorPermissionsManage);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('permission_id', 'granted_by_user_id', 'revoked_by_user_id'),
            'revision' => ['required', 'string', 'size:64'],
            'changes' => ['required', 'array', 'min:1', 'max:'.count(RoleKey::Instructor->delegable())],
            'changes.*' => ['required', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $delegable = array_map(fn (PermissionKey $permission) => $permission->value, RoleKey::Instructor->delegable());
            $changes = $this->input('changes');

            if (is_array($changes) && array_diff(array_keys($changes), $delegable) !== []) {
                $validator->errors()->add('changes', __('institutes.permissions.not_delegable'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'revision' => __('institutes.permissions.fields.revision'),
            'changes' => __('institutes.permissions.fields.changes'),
        ];
    }

    public function revision(): string
    {
        return (string) $this->validated('revision');
    }

    /**
     * @return array<string, bool>
     */
    public function changes(): array
    {
        return array_map(fn ($granted): bool => (bool) $granted, (array) $this->validated('changes'));
    }
}

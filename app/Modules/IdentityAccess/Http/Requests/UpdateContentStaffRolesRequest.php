<?php

namespace App\Modules\IdentityAccess\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A Global Admin changes the content roles of a content-staff account.
 * `changes` lists only the roles to change (role key => granted); `revision`
 * is the value last read. The admin confirms their own password.
 */
final class UpdateContentStaffRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentStaffManage->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $roles = array_map(fn (RoleKey $role) => $role->value, RoleKey::contentRoles());

        return [
            ...array_fill_keys(CreateContentStaffRequest::PROHIBITED, ['prohibited']),
            'current_password' => ['required', 'string', 'max:1024'],
            'revision' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'changes' => ['required', 'array:'.implode(',', $roles), 'min:1', 'max:2'],
            ...array_fill_keys(array_map(fn (string $role) => 'changes.'.$role, $roles), ['sometimes', 'boolean:strict']),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => __('content_staff.fields.current_password'),
            'revision' => __('content_staff.fields.revision'),
            'changes' => __('content_staff.fields.changes'),
            'changes.content_author' => __('content_staff.fields.changes'),
            'changes.content_reviewer' => __('content_staff.fields.changes'),
        ];
    }

    public function currentPassword(): string
    {
        return (string) $this->validated('current_password');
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
        return array_map(fn (mixed $granted): bool => (bool) $granted, (array) $this->validated('changes'));
    }
}

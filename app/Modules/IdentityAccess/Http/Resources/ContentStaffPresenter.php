<?php

namespace App\Modules\IdentityAccess\Http\Resources;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Content-staff accounts as Global Admins see them (`ContentStaffMember`,
 * `CreatedContentStaff`). The email is masked; only active roles are listed;
 * `revision` pins the next role change.
 */
final class ContentStaffPresenter
{
    /**
     * @param  Collection<int, PlatformRoleAssignment>  $contentRows  the account's content-role rows (active and revoked), with role and grantedBy
     * @return array<string, mixed>
     */
    public static function member(User $user, Collection $contentRows): array
    {
        $emails = $user->identities->filter(fn (UserIdentity $identity): bool => $identity->type === IdentityType::Email);
        $email = $emails->firstWhere('is_primary', true) ?? $emails->first();

        return [
            'user_id' => $user->id,
            'display_name' => $user->display_name,
            'email' => $email?->normalized()->masked(),
            'account_status' => $user->status->value,
            'awaiting_first_sign_in' => $user->must_change_password && $user->password_changed_at === null,
            'roles' => $contentRows
                ->whereNull('revoked_at')
                ->sortBy('id')
                ->values()
                ->map(fn (PlatformRoleAssignment $row): array => [
                    'key' => $row->role->key,
                    'granted_at' => $row->granted_at->toIso8601String(),
                    'granted_by' => $row->grantedBy === null ? null : ['id' => $row->grantedBy->id, 'display_name' => $row->grantedBy->display_name],
                ])
                ->all(),
            'revision' => ContentStaffRevision::of($contentRows),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * One account, reading its identities and content-role rows afresh.
     *
     * @return array<string, mixed>
     */
    public static function forUser(User $user): array
    {
        $user->load('identities');

        return self::member($user, ContentStaffRevision::assignments([$user->id])->with('grantedBy')->get());
    }

    /**
     * The new account and its temporary password, shown once.
     *
     * @return array<string, mixed>
     */
    public static function created(User $user, #[\SensitiveParameter] string $password, Carbon $expiresAt): array
    {
        return [
            'member' => self::forUser($user),
            'credentials' => ['temporary_password' => $password, 'expires_at' => $expiresAt->toIso8601String()],
        ];
    }
}

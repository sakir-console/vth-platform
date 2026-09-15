<?php

/*
| Helpers for feature-control and delegation tests. Rows are written directly
| so access evaluation can be tested apart from the management APIs.
*/

require_once __DIR__.'/Guardian.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteFeatureState;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\MembershipPermissionGrant;

if (! function_exists('setFeature')) {
    function setFeature(Institute $institute, FeatureKey $feature, bool $enabled, User $by): InstituteFeatureState
    {
        $state = InstituteFeatureState::query()->where('institute_id', $institute->id)->where('feature_key', $feature->value)->first()
            ?? (new InstituteFeatureState)->forceFill(['institute_id' => $institute->id, 'feature_key' => $feature->value]);
        $state->forceFill([
            'enabled' => $enabled,
            'reason' => $enabled ? null : 'Paused for a test reason.',
            'changed_by_user_id' => $by->id,
            'changed_at' => now(),
            'version' => ($state->version ?? 0) + 1,
        ])->save();

        return $state->refresh();
    }

    function grantPermission(InstituteMembership $membership, PermissionKey $permission, User $by): MembershipPermissionGrant
    {
        $grant = new MembershipPermissionGrant;
        $grant->forceFill([
            'membership_id' => $membership->id,
            'permission_id' => Permission::query()->where('key', $permission->value)->value('id'),
            'granted_by_user_id' => $by->id,
            'granted_at' => now(),
        ])->save();

        return $grant->refresh();
    }

    function instructorMember(Institute $institute, string $phone = '01977777777'): array
    {
        $teacher = applicantUser($phone);

        return [$teacher, memberOf($teacher, $institute, RoleKey::Instructor)];
    }
}

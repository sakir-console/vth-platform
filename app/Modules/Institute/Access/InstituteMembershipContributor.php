<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\AccessContribution;
use App\Modules\IdentityAccess\Access\ContributesAccountAccess;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;

/**
 * Adds institute memberships to /me. Every membership is listed with its
 * status; only usable memberships produce roles, contexts and permissions.
 */
final class InstituteMembershipContributor implements ContributesAccountAccess
{
    public function __construct(
        private readonly InstituteAccess $access,
        private readonly InstituteFeatures $features,
    ) {}

    public function contribute(User $user): AccessContribution
    {
        $roles = $memberships = $contexts = $permissions = [];

        foreach ($this->access->memberships($user) as $membership) {
            $institute = $membership->institute;
            $usable = $this->access->isUsable($user, $membership);
            $roleKeys = $membership->roles->pluck('key')->sort()->values()->all();

            $memberships[] = [
                'id' => $membership->id,
                'status' => $membership->status->value,
                'usable' => $usable,
                'institute' => [
                    'id' => $institute->id,
                    'name' => $institute->name,
                    'name_en' => $institute->name_en,
                    'status' => $institute->status->value,
                ],
                'roles' => $roleKeys,
            ];

            if (! $usable) {
                continue;
            }

            foreach ($roleKeys as $key) {
                $roles[] = ['key' => $key, 'scope' => AccessScope::Institute->value, 'institute_id' => $institute->id];
            }

            $features = $this->features->overview($institute->id);
            $access = $this->access->evaluate($membership, enabledFeatures: $features['enabled']);

            $contexts[] = [
                'type' => AccessScope::Institute->value,
                'key' => 'institute:'.$institute->id,
                'institute_id' => $institute->id,
                'membership_id' => $membership->id,
                'institute_name' => $institute->name,
                'institute_name_en' => $institute->name_en,
                // Which panels this context opens; each request is still authorised by permission.
                'roles' => $roleKeys,
                // Explains paused pages; permissions below are already effective.
                'disabled_features' => array_map(fn (FeatureKey $feature) => $feature->value, $access->disabledFeatures),
                // Permissions the roles or grants authorise that a disabled feature pauses; never usable.
                'paused_permissions' => array_map(fn (PermissionKey $permission) => $permission->value, $access->paused),
                // Disabled features that were never switched on here: not rolled out yet, so nothing was paused.
                'never_enabled_features' => array_map(fn (FeatureKey $feature) => $feature->value, $features['never_enabled']),
            ];

            $permissions[] = [
                'scope' => AccessScope::Institute->value,
                'institute_id' => $institute->id,
                'keys' => array_map(fn (PermissionKey $permission) => $permission->value, $access->permissions),
            ];
        }

        return new AccessContribution($roles, $memberships, $contexts, $permissions);
    }
}

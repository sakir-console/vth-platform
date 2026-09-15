<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use Closure;

/**
 * The institute permission formula (pure; no database):
 *
 *     for each institute role r of the membership:
 *         authorised(r) = (defaults(r) ∪ (grants ∩ delegable(r))) ∩ ceiling(r)
 *     effective = (⋃ authorised(r)) ∩ (core ∪ permissions of enabled features)
 *
 * Core only exempts a permission from feature gating; it never grants one.
 * A permission that is neither core nor in a feature is never effective.
 * Active account, membership and institute, token abilities and resource
 * policies are enforced by the callers.
 */
final class EffectivePermissions
{
    /**
     * @param  iterable<array{role: RoleKey, defaults: list<PermissionKey>}>  $roles
     * @param  list<PermissionKey>  $grants
     * @param  list<FeatureKey>  $enabledFeatures
     * @param  (Closure(PermissionKey): bool)|null  $isCore
     * @param  (Closure(PermissionKey): ?FeatureKey)|null  $featureOf
     */
    public static function compute(iterable $roles, array $grants, array $enabledFeatures, ?Closure $isCore = null, ?Closure $featureOf = null): EffectiveAccess
    {
        $isCore ??= InstitutePermissionMap::isCore(...);
        $featureOf ??= InstitutePermissionMap::featureOf(...);
        $authorised = [];

        foreach ($roles as ['role' => $role, 'defaults' => $defaults]) {
            if ($role->scope() !== AccessScope::Institute) {
                continue;
            }

            $delegable = $role->delegable();
            $candidates = [...$defaults, ...array_filter($grants, fn (PermissionKey $grant): bool => in_array($grant, $delegable, true))];

            foreach ($candidates as $permission) {
                if (in_array($permission, $role->ceiling(), true)) {
                    $authorised[$permission->value] = $permission;
                }
            }
        }

        ksort($authorised);
        $effective = $paused = [];

        foreach ($authorised as $permission) {
            if ($isCore($permission)) {
                $effective[] = $permission;

                continue;
            }

            $feature = $featureOf($permission);

            if ($feature === null) {
                continue;
            }

            if (in_array($feature, $enabledFeatures, true)) {
                $effective[] = $permission;
            } else {
                $paused[] = $permission;
            }
        }

        $disabled = array_values(array_filter(FeatureKey::cases(), fn (FeatureKey $feature): bool => ! in_array($feature, $enabledFeatures, true)));

        return new EffectiveAccess($effective, $paused, $disabled);
    }
}

<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * The outcome of evaluating one membership: effective permissions, the
 * permissions its roles authorise but a disabled feature pauses, and the
 * institute's disabled features.
 */
final readonly class EffectiveAccess
{
    /**
     * @param  list<PermissionKey>  $permissions
     * @param  list<PermissionKey>  $paused
     * @param  list<FeatureKey>  $disabledFeatures
     */
    public function __construct(
        public array $permissions,
        public array $paused,
        public array $disabledFeatures,
    ) {}
}

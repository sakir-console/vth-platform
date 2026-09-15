<?php

namespace App\Modules\Institute\Access;

use App\Modules\Institute\Models\InstituteFeatureState;

/**
 * The features enabled at an institute: stored settings, or each feature's
 * declared default when none is stored. Writers pass `lock` inside their
 * transaction so a concurrent feature change is seen (shared lock, taken
 * after the institute row and before memberships).
 */
final class InstituteFeatures
{
    /**
     * @return list<FeatureKey>
     */
    public function enabled(string $instituteId, bool $lock = false): array
    {
        $stored = InstituteFeatureState::query()
            ->where('institute_id', $instituteId)
            ->when($lock, fn ($query) => $query->sharedLock())
            ->get(['feature_key', 'enabled'])
            ->mapWithKeys(fn (InstituteFeatureState $state) => [$state->feature_key->value => $state->enabled]);

        return array_values(array_filter(
            FeatureKey::cases(),
            fn (FeatureKey $feature): bool => (bool) ($stored[$feature->value] ?? $feature->defaultEnabled()),
        ));
    }

    public function isEnabled(string $instituteId, FeatureKey $feature, bool $lock = false): bool
    {
        return in_array($feature, $this->enabled($instituteId, $lock), true);
    }

    /**
     * Refuses applicant and guardian submissions while the feature is disabled.
     */
    public function require(string $instituteId, FeatureKey $feature): void
    {
        if (! $this->isEnabled($instituteId, $feature, lock: true)) {
            throw InstitutePermissionMap::featureDisabled($feature->permissions()[0], 422);
        }
    }
}

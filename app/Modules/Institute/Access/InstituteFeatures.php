<?php

namespace App\Modules\Institute\Access;

use App\Modules\Institute\Models\InstituteFeatureState;

/**
 * The features enabled at an institute: stored settings, or each feature's
 * declared default when none is stored. Writers pass `lock` inside their
 * transaction so a concurrent feature change is seen (shared lock, taken
 * after the institute row and before memberships).
 *
 * A feature is "never enabled" at an institute when it is off by default
 * and has no stored setting: its first change can only switch it on, and a
 * change to the current state stores nothing (UpdateInstituteFeature). Such
 * a feature has not started there, so nothing was paused; pages explain a
 * pause only for the other disabled features (owner decision O-11 keeps the
 * learning features off everywhere but the pilot institute).
 */
final class InstituteFeatures
{
    /**
     * @return list<FeatureKey>
     */
    public function enabled(string $instituteId, bool $lock = false): array
    {
        return self::resolve($this->stored($instituteId, $lock));
    }

    /**
     * Disabled features that were never switched on at the institute.
     *
     * @return list<FeatureKey>
     */
    public function neverEnabled(string $instituteId): array
    {
        return self::untouched($this->stored($instituteId));
    }

    /**
     * Both lists from one read (the /me contexts).
     *
     * @return array{enabled: list<FeatureKey>, never_enabled: list<FeatureKey>}
     */
    public function overview(string $instituteId): array
    {
        $stored = $this->stored($instituteId);

        return ['enabled' => self::resolve($stored), 'never_enabled' => self::untouched($stored)];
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

    /**
     * @return array<string, bool> stored `enabled` by feature key
     */
    private function stored(string $instituteId, bool $lock = false): array
    {
        return InstituteFeatureState::query()
            ->where('institute_id', $instituteId)
            ->when($lock, fn ($query) => $query->sharedLock())
            ->get(['feature_key', 'enabled'])
            ->mapWithKeys(fn (InstituteFeatureState $state) => [$state->feature_key->value => $state->enabled])
            ->all();
    }

    /**
     * @param  array<string, bool>  $stored
     * @return list<FeatureKey>
     */
    private static function resolve(array $stored): array
    {
        return array_values(array_filter(
            FeatureKey::cases(),
            fn (FeatureKey $feature): bool => (bool) ($stored[$feature->value] ?? $feature->defaultEnabled()),
        ));
    }

    /**
     * @param  array<string, bool>  $stored
     * @return list<FeatureKey>
     */
    private static function untouched(array $stored): array
    {
        return array_values(array_filter(
            FeatureKey::cases(),
            fn (FeatureKey $feature): bool => ! $feature->defaultEnabled() && ! array_key_exists($feature->value, $stored),
        ));
    }
}

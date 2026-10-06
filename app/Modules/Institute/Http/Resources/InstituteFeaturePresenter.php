<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteFeatureState;

/**
 * Feature settings of an institute. Global Admins see who changed a feature,
 * when, why and the version to pin the next change to; the institute's own
 * staff see only whether each feature is enabled.
 */
final class InstituteFeaturePresenter
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function forPlatform(Institute $institute): array
    {
        $states = InstituteFeatureState::query()
            ->where('institute_id', $institute->id)
            ->with('changedBy')
            ->get()
            ->keyBy(fn (InstituteFeatureState $state) => $state->feature_key->value);

        return array_map(function (FeatureKey $feature) use ($states): array {
            /** @var InstituteFeatureState|null $state */
            $state = $states->get($feature->value);

            return [
                'key' => $feature->value,
                'enabled' => $state->enabled ?? $feature->defaultEnabled(),
                'default_enabled' => $feature->defaultEnabled(),
                'version' => $state->version ?? 0,
                'reason' => $state?->reason,
                'changed_at' => $state?->changed_at->toIso8601String(),
                'changed_by' => $state === null ? null : ['id' => $state->changedBy->id, 'display_name' => $state->changedBy->display_name],
                'permissions' => array_map(fn (PermissionKey $permission) => $permission->value, $feature->permissions()),
            ];
        }, FeatureKey::cases());
    }

    /**
     * `never_enabled`: off by default and never switched on at the institute
     * (not rolled out there yet), as opposed to paused after being on.
     *
     * @param  list<FeatureKey>  $enabled
     * @param  list<FeatureKey>  $neverEnabled
     * @return list<array{key: string, enabled: bool, never_enabled: bool}>
     */
    public static function forInstitute(array $enabled, array $neverEnabled = []): array
    {
        return array_map(fn (FeatureKey $feature) => [
            'key' => $feature->value,
            'enabled' => in_array($feature, $enabled, true),
            'never_enabled' => in_array($feature, $neverEnabled, true),
        ], FeatureKey::cases());
    }
}

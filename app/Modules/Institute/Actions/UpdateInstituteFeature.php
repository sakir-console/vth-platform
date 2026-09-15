<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteFeatureState;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A Global Admin enables or disables one feature for one institute.
 *
 * The write is pinned to `version`: a feature without a stored row has
 * version 0 (its declared default applies). The institute row is locked
 * first, then the feature row, so concurrent first updates serialise on the
 * institute and the loser sees the new version; the unique index on
 * (institute, feature) is the final guard. Saved Instructor grants are
 * never touched: they pause while the feature is disabled and apply again
 * when it is re-enabled. Changing to the current state changes nothing.
 */
final class UpdateInstituteFeature
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
        private readonly PlatformAccess $platform,
    ) {}

    public function handle(User $admin, string $instituteId, FeatureKey $feature, bool $enabled, int $version, ?string $reason): void
    {
        try {
            $this->transaction->run(function () use ($admin, $instituteId, $feature, $enabled, $version, $reason): void {
                if (! $this->platform->has($admin, PermissionKey::PlatformInstituteFeaturesManage)) {
                    throw new AuthorizationException;
                }

                // Lock order: institutes → institute_feature_states.
                $institute = Institute::query()->whereKey($instituteId)->lockForUpdate()->firstOrFail();
                $state = InstituteFeatureState::query()
                    ->where('institute_id', $institute->id)
                    ->where('feature_key', $feature->value)
                    ->lockForUpdate()
                    ->first();
                $current = $state->version ?? 0;

                if ($current !== $version) {
                    throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $current]);
                }

                if (($state->enabled ?? $feature->defaultEnabled()) === $enabled) {
                    return;
                }

                $state ??= (new InstituteFeatureState)->forceFill(['institute_id' => $institute->id, 'feature_key' => $feature]);
                $state->forceFill([
                    'enabled' => $enabled,
                    'reason' => $enabled ? null : $reason,
                    'changed_by_user_id' => $admin->id,
                    'changed_at' => now(),
                    'version' => $current + 1,
                ])->save();

                $this->audit->record(
                    $enabled ? 'institute_feature.enabled' : 'institute_feature.disabled',
                    $admin,
                    'institute',
                    $institute->id,
                    ['feature' => $feature->value, 'version' => $current + 1],
                    $institute->id,
                );
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }
}

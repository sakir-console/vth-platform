<?php

namespace App\Modules\Institute\Support;

use App\Modules\Institute\Models\MembershipPermissionGrant;
use Illuminate\Support\Collection;

/**
 * The revision of a membership's grant history: SHA-256 over every grant row
 * (active and revoked) as [id, revoked_at], ordered by id. Any grant or
 * revocation changes it; a membership that never had a grant has the revision
 * of an empty list. Writers compare it while holding the membership row lock,
 * so concurrent saves cannot overwrite each other — including the first one.
 */
final class PermissionGrantRevision
{
    /**
     * @param  Collection<int, MembershipPermissionGrant>  $grants
     */
    public static function of(Collection $grants): string
    {
        return hash('sha256', (string) json_encode($grants
            ->sortBy('id')
            ->values()
            ->map(fn (MembershipPermissionGrant $grant) => [$grant->id, $grant->revoked_at?->toIso8601String()])
            ->all()));
    }
}

<?php

namespace App\Modules\IdentityAccess\Support;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The revision of an account's content-role history: SHA-256 over
 * `json_encode` of every `content_author` / `content_reviewer` assignment
 * (active and revoked) as [id, role_key, revoked_at ISO-8601 or null],
 * ordered by id. Any grant or revocation changes it; an account with no
 * content-role row has the revision of an empty list (EMPTY). Writers
 * compare it while holding the target's user and assignment locks, so two
 * saves starting from the same state cannot both apply.
 */
final class ContentStaffRevision
{
    /** SHA-256 of "[]". */
    public const EMPTY = '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945';

    /**
     * Content-role assignments of the given users (active and revoked), with
     * their role, ordered by id.
     *
     * @param  list<string>  $userIds
     * @return Builder<PlatformRoleAssignment>
     */
    public static function assignments(array $userIds): Builder
    {
        return PlatformRoleAssignment::query()
            ->whereIn('user_id', $userIds)
            ->whereHas('role', fn (Builder $query) => $query
                ->where('scope', AccessScope::Platform->value)
                ->whereIn('key', array_map(fn (RoleKey $role) => $role->value, RoleKey::contentRoles())))
            ->with('role')
            ->orderBy('id');
    }

    /**
     * @param  Collection<int, PlatformRoleAssignment>  $assignments  the content-role rows of one account
     */
    public static function of(Collection $assignments): string
    {
        return hash('sha256', (string) json_encode($assignments
            ->sortBy('id')
            ->values()
            ->map(fn (PlatformRoleAssignment $assignment) => [$assignment->id, $assignment->role->key, $assignment->revoked_at?->toIso8601String()])
            ->all()));
    }
}

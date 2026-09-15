<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Auth\TemporaryPassword;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Support\GuardianLinks;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * An Institute Admin adds a guardian to a student, inside the caller's
 * transaction (which holds the child's row and institute locks).
 *
 * - None of the identifiers belongs to an account: a guardian account is
 *   created with a one-time temporary password and the link is verified,
 *   because the institute vouches for the person.
 * - All identifiers belong to one existing account: nothing about that
 *   account changes; an invitation waits for the guardian to accept.
 * - Mixed new and existing identifiers, or identifiers of different accounts:
 *   refused, so an existing account is never overwritten or attached.
 */
final class AddGuardianToStudent
{
    public function __construct(
        private readonly InstituteAuthority $authority,
        private readonly AssignAccountRole $roles,
        private readonly GuardianLinks $links,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @return array{state: 'created'|'invited', link: GuardianStudentLink, credentials: array{temporary_password: string, expires_at: Carbon}|null}
     */
    public function handle(User $admin, string $instituteId, User $student, string $displayName, array $identifiers, string $relationship, string $locale): array
    {
        $matches = UserIdentity::query()
            ->where(function ($query) use ($identifiers): void {
                foreach ($identifiers as $identifier) {
                    $query->orWhere(fn ($match) => $match->where('type', $identifier->type)->where('identifier', $identifier->value));
                }
            })
            ->get(['user_id']);

        if ($matches->isEmpty()) {
            return $this->create($admin, $instituteId, $student, $displayName, $identifiers, $relationship, $locale);
        }

        if ($matches->pluck('user_id')->unique()->count() === 1 && $matches->count() === count($identifiers)) {
            return $this->invite($admin, $instituteId, $student, (string) $matches->first()->user_id, $relationship);
        }

        throw ValidationException::withMessages(['guardian.phone' => [__('guardians.accounts.identifier_conflict')]]);
    }

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @return array{state: 'created', link: GuardianStudentLink, credentials: array{temporary_password: string, expires_at: Carbon}}
     */
    private function create(User $admin, string $instituteId, User $student, string $displayName, array $identifiers, string $relationship, string $locale): array
    {
        $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteGuardianAccountsCreate);
        $this->links->assertCapacity($student->id);

        $password = TemporaryPassword::generate();
        $expiresAt = now()->addHours((int) config('vth.guardians.temporary_password_ttl_hours'));

        $guardian = new User;
        $guardian->forceFill([
            'display_name' => $displayName,
            'password' => $password,
            'locale' => $locale,
            'status' => AccountStatus::Active,
            'must_change_password' => true,
            'password_changed_at' => null,
            'temporary_password_expires_at' => $expiresAt,
        ])->save();

        foreach ($identifiers as $identifier) {
            $guardian->identities()->create(['type' => $identifier->type, 'identifier' => $identifier->value, 'is_primary' => true, 'verified_at' => null]);
        }

        $this->audit->record('account.created_by_institute_admin', $admin, 'user', $guardian->id, [
            'identity_types' => array_map(fn (NormalizedIdentifier $identifier) => $identifier->type->value, $identifiers),
            'institute_id' => $instituteId,
        ], $instituteId);
        $this->roles->handle($guardian, RoleKey::Guardian, $admin);

        $link = new GuardianStudentLink;
        $link->forceFill([
            'guardian_user_id' => $guardian->id,
            'institute_id' => $instituteId,
            'origin' => GuardianLinkOrigin::InstituteAdmin,
            'status' => GuardianLinkStatus::PendingVerification,
            'relationship' => $relationship,
            'is_primary' => false,
            'linked_by_user_id' => $admin->id,
            'version' => 0,
        ]);
        $this->links->markVerified($link, $student->id, $admin->id);

        $this->audit->record('guardian_link.verified', $admin, 'guardian_link', $link->id, ['student_user_id' => $student->id, 'is_primary' => $link->is_primary], $instituteId);

        return ['state' => 'created', 'link' => $link, 'credentials' => ['temporary_password' => $password, 'expires_at' => $expiresAt]];
    }

    /**
     * @return array{state: 'invited', link: GuardianStudentLink, credentials: null}
     */
    private function invite(User $admin, string $instituteId, User $student, string $guardianId, string $relationship): array
    {
        $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteGuardianLinksDecide);

        if ($guardianId === $admin->id) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkSelfReviewForbidden, 403);
        }

        $guardian = User::query()->whereKey($guardianId)->lockForUpdate()->firstOrFail();
        StudentGuardianGuard::refuseStudentAccount($guardian);
        $this->links->assertNotLinked($guardian->id, $student->id);
        $this->links->assertCapacity($student->id);

        $link = new GuardianStudentLink;
        $link->forceFill([
            'guardian_user_id' => $guardian->id,
            'student_user_id' => $student->id,
            'institute_id' => $instituteId,
            'origin' => GuardianLinkOrigin::InstituteAdmin,
            'status' => GuardianLinkStatus::PendingGuardianAcceptance,
            'relationship' => $relationship,
            'is_primary' => false,
            'linked_by_user_id' => $admin->id,
            'verified_by_user_id' => $admin->id,
            'version' => 1,
        ])->save();

        $this->audit->record('guardian_link.invited', $admin, 'guardian_link', $link->id, ['student_user_id' => $student->id], $instituteId);

        return ['state' => 'invited', 'link' => $link, 'credentials' => null];
    }
}

<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Renames or re-dates a draft or active session, pinned to its version.
 * Closed sessions are immutable.
 */
final class UpdateAcademicSession
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $admin, string $instituteId, string $sessionId, int $version, string $name, string $startsOn, string $endsOn): AcademicSession
    {
        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $version, $name, $startsOn, $endsOn): AcademicSession {
                $session = $this->locks->writableSession($instituteId, $sessionId, sessionForUpdate: true);
                AcademicLocks::assertVersion($session, $version);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteAcademicStructureManage);

                $session->forceFill(['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'version' => $session->version + 1])->save();
                $this->audit->record('academic_session.updated', $admin, 'academic_session', $session->id, ['academic_session_id' => $session->id, 'version' => $session->version], $instituteId);

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureDuplicate, 422, ['field' => 'name']);
        }
    }
}

<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Models\Institute;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * An Institute Admin creates a draft session. Names are unique per institute.
 */
final class CreateAcademicSession
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly InstituteAuthority $authority,
        private readonly InstituteFeatures $features,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $admin, string $instituteId, string $name, string $startsOn, string $endsOn): AcademicSession
    {
        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $name, $startsOn, $endsOn): AcademicSession {
                Institute::query()->whereKey($instituteId)->sharedLock()->firstOrFail();
                $this->features->enabled($instituteId, lock: true);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteAcademicStructureManage);

                $session = new AcademicSession;
                $session->forceFill([
                    'institute_id' => $instituteId,
                    'name' => $name,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                    'status' => AcademicSessionStatus::Draft,
                    'created_by_user_id' => $admin->id,
                ])->save();

                $this->audit->record('academic_session.created', $admin, 'academic_session', $session->id, ['academic_session_id' => $session->id], $instituteId);

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureDuplicate, 422, ['field' => 'name']);
        }
    }
}

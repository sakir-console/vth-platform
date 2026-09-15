<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\Institute;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;

/**
 * The Institute Admin confirms the approved institute profile. Idempotent:
 * the first confirmation is kept.
 */
final class CompleteInstituteSetup
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $admin, CurrentInstitute $context): Institute
    {
        return $this->transaction->run(function () use ($admin, $context): Institute {
            $institute = Institute::query()->whereKey($context->institute->id)->lockForUpdate()->firstOrFail();

            if ($institute->setup_completed_at === null) {
                $institute->forceFill(['setup_completed_at' => now(), 'setup_completed_by_user_id' => $admin->id])->save();
                $this->audit->record('institute.setup_completed', $admin, 'institute', $institute->id, ['membership_id' => $context->membership->id], $institute->id);
            }

            return $institute;
        });
    }
}

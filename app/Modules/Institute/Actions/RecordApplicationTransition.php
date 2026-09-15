<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationStatusHistory;
use App\Modules\Institute\Support\ApplicationFields;
use App\Support\Audit\AuditRecorder;

/**
 * Writes the status history row and the matching audit record for a
 * lifecycle step. Notes stay in the history table; the audit record keeps
 * only statuses and identifiers.
 */
final class RecordApplicationTransition
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function handle(
        InstituteApplication $application,
        ?ApplicationStatus $from,
        User $actor,
        ApplicationActorRole $actorRole,
        string $event,
        ?string $visibleNote = null,
        ?string $internalNote = null,
        bool $withSnapshot = false,
        ?string $instituteId = null,
    ): InstituteApplicationStatusHistory {
        $history = new InstituteApplicationStatusHistory;
        $history->forceFill([
            'application_id' => $application->id,
            'from_status' => $from,
            'to_status' => $application->status,
            'actor_user_id' => $actor->id,
            'actor_role' => $actorRole,
            'applicant_visible_note' => $visibleNote,
            'internal_note' => $internalNote,
            'snapshot' => $withSnapshot ? ApplicationFields::snapshot($application) : null,
            'created_at' => now(),
        ])->save();

        $this->audit->record($event, $actor, 'institute_application', $application->id, array_filter([
            'from_status' => $from?->value,
            'to_status' => $application->status->value,
            'history_id' => $history->id,
            'submission_count' => $withSnapshot ? $application->submission_count : null,
            'institute_id' => $instituteId,
        ], fn (mixed $value) => $value !== null), $instituteId);

        return $history;
    }
}

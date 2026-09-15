<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Models\InstructorApplicationStatusHistory;
use App\Support\Audit\AuditRecorder;

/**
 * Writes the status history row and the matching audit record for an
 * instructor application step. Notes stay in the history table; the audit
 * record keeps only statuses and identifiers.
 */
final class RecordInstructorApplicationTransition
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function handle(
        InstructorApplication $application,
        ?InstructorApplicationStatus $from,
        User $actor,
        ApplicationActorRole $actorRole,
        string $event,
        ?string $visibleNote = null,
        ?string $internalNote = null,
    ): InstructorApplicationStatusHistory {
        $history = new InstructorApplicationStatusHistory;
        $history->forceFill([
            'application_id' => $application->id,
            'from_status' => $from,
            'to_status' => $application->status,
            'actor_user_id' => $actor->id,
            'actor_role' => $actorRole,
            'applicant_visible_note' => $visibleNote,
            'internal_note' => $internalNote,
            'created_at' => now(),
        ])->save();

        $this->audit->record($event, $actor, 'instructor_application', $application->id, array_filter([
            'from_status' => $from?->value,
            'to_status' => $application->status->value,
            'history_id' => $history->id,
            'origin' => $application->origin->value,
        ], fn (mixed $value) => $value !== null), $application->institute_id);

        return $history;
    }
}

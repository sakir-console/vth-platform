<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Support\LearnerClock;

/**
 * T10: a published class check closed by its teacher (spec §5.6 Close,
 * §6.1, §6.4). In one teacher transaction: the re-checks, the assignment S
 * (404), the assessment FOR UPDATE (404), `version` (409), status
 * `published` (409 assessment.invalid_transition + status) and today on or
 * after `opens_on` (409 assessment.not_open + phase, opens_on, closes_on);
 * closed is final, attempts and sheets become read-only; the audit row.
 */
final class CloseAssessment
{
    public function __construct(
        private readonly AssessmentLocks $locks,
        private readonly AssessmentAudit $audit,
    ) {}

    public function handle(User $actor, string $instituteId, string $assignmentId, string $assessmentId, int $version): Assessment
    {
        return $this->locks->write(function () use ($actor, $instituteId, $assignmentId, $assessmentId, $version): Assessment {
            $membership = $this->locks->recheck($actor, $instituteId);
            $assignment = $this->locks->assignment($membership, $assignmentId);
            $assessment = $this->locks->assessment($assignment, $assessmentId);
            AssessmentLocks::version($assessment, $version);
            AssessmentLocks::status($assessment, 'published');
            AssessmentLocks::opened($assessment, LearnerClock::today());

            $assessment->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by_user_id' => $actor->id,
                'version' => $assessment->version + 1,
            ])->save();
            $assessment->refresh();

            $this->audit->lifecycle('closed', $actor, $assessment, $assignment->id, [
                'item_count' => $assessment->item_count, 'from_status' => 'published', 'to_status' => 'closed', 'version' => $assessment->version,
            ]);

            return $assessment;
        });
    }
}

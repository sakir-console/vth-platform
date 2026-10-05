<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Support\Facades\DB;

/**
 * T11: a class check cancelled (spec §5.6 Cancel, §6.1, §6.4). In one
 * teacher transaction: the re-checks, the assignment S (404), the
 * assessment FOR UPDATE (404) and `version` (409). A draft is cancelled; a
 * published check only while no attempt and no paper sheet exists (409
 * assessment.has_responses); any other status answers 409
 * assessment.invalid_transition + status. The existence reads are locking
 * reads (`sharedLock`, `limit 1`): an attempt or a sheet can be inserted
 * only by a writer that holds at least a shared lock on the assessment row,
 * so under this transaction's X lock they see every row committed before
 * it was granted, also when this transaction's snapshot predates them.
 * A cancelled check keeps its `published_at` (C6). The audit row.
 */
final class CancelAssessment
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
            AssessmentLocks::status($assessment, 'draft', 'published');
            $from = $assessment->status->value;

            if ($from === 'published') {
                $responses = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->limit(1)->sharedLock()->first(['id']) !== null
                    || DB::table('assessment_paper_sheets')->where('assessment_id', $assessment->id)->limit(1)->sharedLock()->first(['id']) !== null;

                if ($responses) {
                    throw new RefusedRequest(ApiErrorCode::AssessmentHasResponses, 409);
                }
            }

            $assessment->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actor->id,
                'version' => $assessment->version + 1,
            ])->save();
            $assessment->refresh();

            $this->audit->lifecycle('cancelled', $actor, $assessment, $assignment->id, [
                'item_count' => $assessment->item_count, 'from_status' => $from, 'to_status' => 'cancelled', 'version' => $assessment->version,
            ]);

            return $assessment;
        });
    }
}

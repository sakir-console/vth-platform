<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\AssessmentProblems;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Support\LearnerClock;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

/**
 * T9: a draft class check published (spec §5.6 Publish, §6.4 T9, D-207).
 * In one teacher transaction: the re-checks, the assignment S (404), the
 * assessment FOR UPDATE (404), `version` (409) and status `draft` (409);
 * then the content-chain shared locks in chain order (`curricula` → the
 * current curriculum version → the items' `contents` → `content_versions`,
 * ascending ids); the problems re-run against those locked, latest
 * committed rows (422 assessment.incomplete + problems); fewer than
 * `vth.assessment.open_per_class_max` published checks of the section ×
 * class subject (422 assessment.open_limit + max; a plain count, R12); the
 * items are frozen; the audit row.
 */
final class PublishAssessment
{
    public function __construct(
        private readonly AssessmentLocks $locks,
        private readonly AssessmentProblems $problems,
        private readonly AssessmentAudit $audit,
    ) {}

    public function handle(User $actor, string $instituteId, string $assignmentId, string $assessmentId, int $version): Assessment
    {
        return $this->locks->write(function () use ($actor, $instituteId, $assignmentId, $assessmentId, $version): Assessment {
            $membership = $this->locks->recheck($actor, $instituteId);
            $assignment = $this->locks->assignment($membership, $assignmentId);
            $assessment = $this->locks->assessment($assignment, $assessmentId);
            AssessmentLocks::version($assessment, $version);
            AssessmentLocks::status($assessment, 'draft');

            $current = $this->locks->curriculumParents($assessment->curriculum_id);
            $items = $assessment->items()->get();
            $statuses = $this->locks->contents($items->pluck('content_id')->all(), $items->pluck('content_version_id')->all());
            $problems = $this->problems->for($assessment, $items, LearnerClock::today(), $current?->id, $statuses);

            if ($problems !== []) {
                throw new RefusedRequest(ApiErrorCode::AssessmentIncomplete, 422, ['problems' => $problems]);
            }

            $max = (int) config('vth.assessment.open_per_class_max');
            $open = Assessment::query()
                ->where('class_section_id', $assessment->class_section_id)
                ->where('class_subject_id', $assessment->class_subject_id)
                ->where('status', 'published')
                ->count();

            if ($open >= $max) {
                throw new RefusedRequest(ApiErrorCode::AssessmentOpenLimit, 422, ['max' => $max]);
            }

            $assessment->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'published_by_user_id' => $actor->id,
                'item_count' => $items->count(),
                'version' => $assessment->version + 1,
            ])->save();
            $assessment->refresh();

            $this->audit->lifecycle('published', $actor, $assessment, $assignment->id, [
                'item_count' => $assessment->item_count, 'from_status' => 'draft', 'to_status' => 'published', 'version' => $assessment->version,
            ]);

            return $assessment;
        });
    }
}

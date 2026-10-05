<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentAttempt;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Assessment\Support\StudentAssessmentScope;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\RunTransitions;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * S5: the child hands in their own attempt (spec §4.5, §5.6, §6.4 S5,
 * D-208). Under the child's profile lock: W0, the check locked shared in
 * scope for the current enrolment (404), the child's attempt (404) FOR
 * UPDATE; an attempt already handed in answers 200 (state-idempotent); a
 * check no longer open answers 409 assessment.attempt_closed + status;
 * otherwise the attempt becomes `submitted` at the transaction's instant.
 * Unanswered items count as wrong.
 */
final class SubmitAttempt
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly StudentAssessmentScope $scope,
    ) {}

    /**
     * @return array{assessment: Assessment, attempt: AssessmentAttempt, enrollment: StudentEnrollment, now: CarbonImmutable}
     */
    public function handle(User $student, string $instituteId, string $assessmentId): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $assessmentId): array {
            $assessment = $this->scope->lockedAssessment($current, $assessmentId);
            $attemptId = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->where('student_user_id', $student->id)->value('id');

            if ($attemptId === null) {
                throw new NotFoundHttpException;
            }

            $attempt = AssessmentAttempt::query()->whereKey($attemptId)->lockForUpdate()->firstOrFail();
            $result = fn (): array => ['assessment' => $assessment, 'attempt' => AssessmentAttempt::query()->findOrFail($attempt->id), 'enrollment' => $current, 'now' => $now];

            if ($attempt->status->value === 'submitted') {
                return $result();
            }

            $phase = AssessmentPhase::forStudent($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), RunTransitions::date($now))->value;

            if ($phase !== 'open') {
                throw new RefusedRequest(ApiErrorCode::AssessmentAttemptClosed, 409, ['status' => 'ended']);
            }

            $stamp = LearnerClock::stamp($now);
            DB::table('assessment_attempts')->where('id', $attempt->id)->update([
                'status' => 'submitted',
                'submitted_at' => $stamp,
                'last_activity_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            return $result();
        }, PermissionKey::InstituteAssessmentsTake);
    }
}

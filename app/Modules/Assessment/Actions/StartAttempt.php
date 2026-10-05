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
use Illuminate\Support\Str;

/**
 * S3: the child starts (or resumes) their own attempt at an in-app class
 * check (spec §4.5, §5.6, §6.4 S3, §6.6, D-208). Under the child's profile
 * lock (LearnerLocks::write with `institute.assessments.take`):
 *
 * 1. W0: the profile, the transaction's `$now`, the re-check, the current
 *    enrolment S (404);
 * 2. StudentAssessmentScope::lockedAssessment(): the check in scope for the
 *    **current** enrolment, locked shared (404; before any replay, so a
 *    child who moved section writes nothing);
 * 3. the start-key replay by (child, start_key): this check → 200
 *    Idempotent-Replayed; another check → 422 learning.key_reused;
 * 4. the phase must be `open` (409 assessment.not_open + phase, opens_on,
 *    closes_on);
 * 5. the child's existing attempt is resumed (200), otherwise a new one is
 *    inserted (201).
 */
final class StartAttempt
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly StudentAssessmentScope $scope,
    ) {}

    /**
     * @return array{assessment: Assessment, attempt: AssessmentAttempt, enrollment: StudentEnrollment, now: CarbonImmutable, created: bool, replayed: bool}
     */
    public function handle(User $student, string $instituteId, string $assessmentId, string $startKey): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $assessmentId, $startKey): array {
            $assessment = $this->scope->lockedAssessment($current, $assessmentId);
            $result = fn (string $attemptId, bool $created, bool $replayed): array => [
                'assessment' => $assessment,
                'attempt' => AssessmentAttempt::query()->findOrFail($attemptId),
                'enrollment' => $current,
                'now' => $now,
                'created' => $created,
                'replayed' => $replayed,
            ];

            $stored = DB::table('assessment_attempts')->where('student_user_id', $student->id)->where('start_key', $startKey)->first(['id', 'assessment_id']);

            if ($stored !== null) {
                if ((string) $stored->assessment_id !== $assessment->id) {
                    throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
                }

                return $result((string) $stored->id, false, true);
            }

            $date = RunTransitions::date($now);
            $opensOn = $assessment->opens_on?->toDateString();
            $closesOn = $assessment->closes_on?->toDateString();
            $phase = AssessmentPhase::forStudent($assessment->status->value, $opensOn, $closesOn, $date)->value;

            if ($phase !== 'open') {
                throw new RefusedRequest(ApiErrorCode::AssessmentNotOpen, 409, ['phase' => $phase, 'opens_on' => $opensOn, 'closes_on' => $closesOn]);
            }

            $existing = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->where('student_user_id', $student->id)->value('id');

            if ($existing !== null) {
                return $result((string) $existing, false, false);
            }

            $id = strtolower((string) Str::ulid());
            $stamp = LearnerClock::stamp($now);

            DB::table('assessment_attempts')->insert([
                'id' => $id,
                'assessment_id' => $assessment->id,
                'delivery' => 'in_app',
                'institute_id' => $assessment->institute_id,
                'class_section_id' => $assessment->class_section_id,
                'class_subject_id' => $assessment->class_subject_id,
                'subject_id' => $assessment->subject_id,
                'student_user_id' => $student->id,
                'student_enrollment_id' => $current->id,
                'status' => 'open',
                'start_key' => $startKey,
                'started_on' => $date,
                'started_at' => $stamp,
                'last_activity_at' => $stamp,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            return $result($id, true, false);
        }, PermissionKey::InstituteAssessmentsTake);
    }
}

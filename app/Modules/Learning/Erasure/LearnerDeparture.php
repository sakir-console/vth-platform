<?php

namespace App\Modules\Learning\Erasure;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Learning\Support\LearnerTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * When a child "left" an institute (owner decision O-12), read from the
 * Phase 1/2 records only:
 *
 * - The child has left institute I when no enrolment of the child at I is
 *   live (`planned` or `active`). A live enrolment, including a re-enrolment
 *   after an earlier departure, means the child has not left, whatever the
 *   membership says.
 * - The departure instant is the later of the child's last enrolment end at
 *   I (max `student_enrollments.ended_at`; every non-live enrolment has one,
 *   by CHECK) and the membership end at I (`institute_memberships.revoked_at`
 *   when the membership is `revoked`). A suspended membership is a pause,
 *   not an end. A membership that stays `active` after the last enrolment
 *   ended does not keep the history: V1 never revokes a student's
 *   membership (a withdrawal, transfer or the end of Class 5 only ends the
 *   enrolment), so "still a member" can only mean "still enrolled".
 * - The history at I is due for erasure when the departure instant is at or
 *   before the cutoff, `now − vth.retention.learner_history_months` (12):
 *   left 364 days ago is kept, 366 days ago is erased.
 *
 * Only pairs (child, institute) that still have learner rows there are
 * returned, so a finished erasure is never repeated (idempotent).
 */
final class LearnerDeparture
{
    /**
     * Learner rows of one enrolment `e`: runs, foundation walks, in-app
     * attempts and paper sheets each reference the enrolment (every other
     * learner row hangs off these). Each probe uses the table's enrolment
     * FK index, whose leftmost column is the enrolment id.
     */
    private const HAS_ROWS = 'exists (select 1 from `learning_runs` as `r` where `r`.`student_enrollment_id` = `e`.`id`)'
        .' or exists (select 1 from `learning_remediations` as `w` where `w`.`student_enrollment_id` = `e`.`id`)'
        .' or exists (select 1 from `assessment_attempts` as `a` where `a`.`student_enrollment_id` = `e`.`id`)'
        .' or exists (select 1 from `assessment_paper_sheets` as `s` where `s`.`student_enrollment_id` = `e`.`id`)';

    public static function cutoff(CarbonInterface $now): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->subMonthsNoOverflow((int) config('vth.retention.learner_history_months'));
    }

    /**
     * The children whose history at an institute is due for erasure, ordered
     * by child, then institute. Plain reads; the Action re-checks each pair
     * under locks before every delete.
     *
     * @return list<DepartedLearner>
     */
    public function due(CarbonInterface $now): array
    {
        $cutoff = self::cutoff($now);
        $candidates = DB::table('student_enrollments as e')
            ->join('institute_memberships as m', 'm.id', '=', 'e.membership_id')
            // A live enrolment of the child at the institute keeps everything (student_status_index).
            ->whereNotExists(fn (Builder $live) => $live->from('student_enrollments as l')
                ->whereColumn('l.student_user_id', 'e.student_user_id')
                ->whereColumn('l.institute_id', 'e.institute_id')
                ->whereIn('l.status', EnrollmentStatus::liveValues()))
            ->select('e.student_user_id', 'e.institute_id', 'm.status as membership_status', 'm.revoked_at')
            ->selectRaw('max(`e`.`ended_at`) as `last_ended_at`')
            ->selectRaw('max(case when '.self::HAS_ROWS.' then 1 else 0 end) as `has_rows`')
            ->groupBy('e.student_user_id', 'e.institute_id', 'm.status', 'm.revoked_at')
            ->havingRaw('`has_rows` = 1 and max(`e`.`ended_at`) <= ?', [$cutoff])
            ->orderBy('e.student_user_id')
            ->orderBy('e.institute_id')
            ->get();

        $due = [];

        foreach ($candidates as $row) {
            $departedAt = self::departedAt($row->last_ended_at, (string) $row->membership_status, $row->revoked_at);

            if ($departedAt === null || $departedAt->greaterThan($cutoff)) {
                continue;
            }

            $due[] = new DepartedLearner(
                (string) $row->student_user_id,
                (string) $row->institute_id,
                DB::table('student_enrollments')->where('student_user_id', $row->student_user_id)->where('institute_id', $row->institute_id)
                    ->orderBy('id')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(),
                $departedAt,
            );
        }

        return $due;
    }

    /**
     * Re-checks a pair inside the erasing transaction: the child's
     * membership, then enrolments, at the institute with shared locks, in
     * the institute chain's order (memberships → student_enrollments; after
     * the profile lock when the caller holds it). The pair is still due when
     * the enrolments are exactly those of the decision (no re-enrolment
     * since), none is live, and the departure is still at or before the
     * cutoff (a membership revoked since then moves it later).
     */
    public function stillDue(DepartedLearner $learner, CarbonInterface $cutoff): bool
    {
        $membership = DB::table('institute_memberships')
            ->where('institute_id', $learner->instituteId)
            ->where('user_id', $learner->studentId)
            ->sharedLock()
            ->first(['status', 'revoked_at']);
        $enrollments = DB::table('student_enrollments')
            ->where('student_user_id', $learner->studentId)
            ->where('institute_id', $learner->instituteId)
            ->orderBy('id')
            ->sharedLock()
            ->get(['id', 'status', 'ended_at']);

        if ($membership === null || $enrollments->pluck('id')->map(fn (mixed $id): string => (string) $id)->all() !== $learner->enrollmentIds) {
            return false;
        }

        if ($enrollments->contains(fn (object $row): bool => in_array((string) $row->status, EnrollmentStatus::liveValues(), true))) {
            return false;
        }

        $departedAt = self::departedAt($enrollments->max('ended_at'), (string) $membership->status, $membership->revoked_at);

        return $departedAt !== null && $departedAt->lessThanOrEqualTo($cutoff);
    }

    /**
     * The later of the last enrolment end and the membership end (a revoked
     * membership's `revoked_at`); null when no enrolment ever ended.
     */
    public static function departedAt(mixed $lastEndedAt, string $membershipStatus, mixed $revokedAt): ?CarbonImmutable
    {
        $ended = LearnerTime::instant($lastEndedAt);

        if ($ended === null) {
            return null;
        }

        $revoked = $membershipStatus === MembershipStatus::Revoked->value ? LearnerTime::instant($revokedAt) : null;

        return $revoked !== null && $revoked->greaterThan($ended) ? $revoked : $ended;
    }
}

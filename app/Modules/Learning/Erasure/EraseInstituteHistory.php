<?php

namespace App\Modules\Learning\Erasure;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\MasteryMachine;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Erases one child's learning and assessment history at one institute the
 * child left (owner decision O-12; spec Phase 4 §3.0, Phase 5 §3.8). Run by
 * `vth:learning:erase-departed`; this directory is the one place allowed to
 * delete or update the append-only learner tables (LearningAppendOnlyTest).
 *
 * Provisional decisions (recorded for the owner's review):
 *
 * - R1 "Left" (LearnerDeparture): no live enrolment at the institute, and
 *   the departure instant is the later of the last enrolment end and the
 *   membership end (`revoked_at`). Re-enrolled → never erased. Due one year
 *   (12 months) after the departure.
 * - R2 Scope: the rows of the child's enrolments at that institute as they
 *   stood when the erasure was decided: foundation walks and runs of those
 *   enrolments (plus any run of such a walk), and everything that hangs off
 *   them — drawn questions, answers, confusions, evidence, observations,
 *   walk steps, stars and badges earned there — and the in-app attempts with
 *   their answers. A later re-enrolment's rows are never in scope.
 * - R3 Paper results: the child's paper sheets and marks at that institute
 *   are per-child assessment rows too ("any other per-child learner rows"),
 *   so they are erased with the rest, in their own institute-chain
 *   transactions (§3.8). The assessments and their items belong to the
 *   teacher's class and stay.
 * - R4 Mastery is global per child (D-162). Only the departed institute's
 *   evidence is erased; then, for every concept that had evidence there,
 *   the projection is rebuilt as MasteryMachine::fold of the child's
 *   remaining evidence, and the recorded `from_state`/`to_state` of the
 *   remaining evidence rows of that concept are restated to the same fold,
 *   so neither the projection nor the evidence log carries a trace of, or
 *   contradicts, the erased history. A concept with no remaining evidence
 *   loses its mastery row (it is `not_started` again). The recompute and
 *   the evidence delete are one transaction, so the projection never
 *   disagrees with the evidence that exists.
 * - R5 Stars and badges are award events, not projections: those earned at
 *   the departed institute (their run is in scope) are erased; those earned
 *   elsewhere stay, even when a count or streak badge partly rested on
 *   erased runs (the child keeps what was awarded; a guardian never sees
 *   such a badge, §6.11). Streaks, misconception states, the guardian card
 *   and teacher views are computed on read (D-218), so they follow the
 *   remaining rows without any rewrite.
 * - R6 Answers elsewhere keep their recorded `is_evidence` (an eligibility
 *   fact of the moment they were given; stars and observations reference it
 *   by FK).
 * - R7 When the child has left every institute and no learner row remains,
 *   the `learning_profiles` row is deleted too (all learner rows erased); it
 *   is kept while any learner row remains or any enrolment is live
 *   (re-created on the next learner write otherwise).
 * - R8 Never touched: accounts, identities, memberships, enrolments and
 *   their events, guardian links, applications, assessments and items,
 *   curriculum and content, and audit_logs (their own retention).
 * - R9 Locks and batches: every batch is a short ConcurrentTransaction that
 *   locks the child's `learning_profiles` row FOR UPDATE first (the learner
 *   chain's first lock), re-checks the departure (membership S →
 *   enrolments S, the institute chain's order) and deletes at most
 *   `vth.retention.erasure_batch_size` rows of one table by primary key, in
 *   the reserved children-first order. Paper batches take no profile lock:
 *   membership S → enrolments S → assessments S (ascending) → sheets X
 *   (ascending) → their marks deleted → the sheets deleted.
 * - R10 If a re-check fails mid-way (re-enrolled, or a membership revoked
 *   later), the erasure stops: what is already erased stays erased (always
 *   children-first, so nothing dangles), the rest is kept, and the audit
 *   row says `interrupted`.
 * - R11 One audit row per erasure (`learning.history_erased`, system actor,
 *   subject = the child's user id, institute id): counts per table and of
 *   mastery rows recomputed/removed and evidence rows restated, the outcome
 *   and whether the profile went. No dates, answers, states or other values.
 */
final class EraseInstituteHistory
{
    /** The reserved children-first order (§3.0, extended by §3.8); mastery is special (R4). */
    public const LEARNER_ORDER = [
        'learning_misconception_observations', 'learning_badge_awards', 'learning_star_events', 'learning_remediation_steps',
        'learning_concept_mastery', 'learning_concept_evidence', 'learning_confusions', 'learning_responses', 'learning_run_questions',
        'learning_runs', 'learning_remediations', 'assessment_answers', 'assessment_attempts',
    ];

    public const PAPER_ORDER = ['assessment_paper_marks', 'assessment_paper_sheets'];

    public function __construct(
        private readonly ConcurrentTransaction $transactions,
        private readonly LearnerLocks $locks,
        private readonly LearnerDeparture $departure,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(DepartedLearner $learner, CarbonInterface $cutoff): ErasureResult
    {
        $result = new ErasureResult(array_fill_keys([...self::LEARNER_ORDER, ...self::PAPER_ORDER], 0));

        try {
            $this->erase($learner, $cutoff, $result);
        } catch (Throwable $exception) {
            $result->outcome = ErasureResult::FAILED;

            try {
                $this->record($learner, $result);
            } catch (Throwable) {
                // The original failure is the one to report.
            }

            throw $exception;
        }

        $this->record($learner, $result);

        return $result;
    }

    /**
     * Counts what handle() would erase, writing nothing (plain reads).
     */
    public function dryRun(DepartedLearner $learner): ErasureResult
    {
        $result = new ErasureResult([], outcome: ErasureResult::DRY_RUN);

        foreach ($this->scopes($learner) as $table => $scope) {
            $result->erased[$table] = $table === 'learning_concept_mastery' ? 0 : DB::table($table)->where($scope)->count();
        }

        foreach ($this->paperScopes($learner) as $table => $scope) {
            $result->erased[$table] = DB::table($table)->where($scope)->count();
        }

        [$projection, , $concepts, $restated] = $this->refold($learner);
        $result->mastery = ['recomputed' => count(array_intersect($concepts, array_keys($projection))), 'removed' => count(array_diff($concepts, array_keys($projection))), 'evidence_restated' => count($restated)];
        $result->erased['learning_concept_mastery'] = $result->mastery['removed'];

        return $result;
    }

    private function erase(DepartedLearner $learner, CarbonInterface $cutoff, ErasureResult $result): void
    {
        foreach ($this->scopes($learner) as $table => $scope) {
            $done = $table === 'learning_concept_mastery'
                ? $this->masteryAndEvidence($learner, $cutoff, $result)
                : ($table === 'learning_concept_evidence' ? true : $this->sweep($learner, $cutoff, $table, $scope, $result));

            if (! $done) {
                $result->outcome = ErasureResult::INTERRUPTED;

                return;
            }
        }

        if (! $this->sweepPaper($learner, $cutoff, $result)) {
            $result->outcome = ErasureResult::INTERRUPTED;

            return;
        }

        $result->profileRemoved = $this->removeEmptyProfile($learner->studentId);
    }

    /**
     * Deletes one table's in-scope rows in batches, each in its own short
     * transaction under the profile lock and a fresh departure re-check.
     *
     * @param  Closure(Builder): mixed  $scope
     */
    private function sweep(DepartedLearner $learner, CarbonInterface $cutoff, string $table, Closure $scope, ErasureResult $result): bool
    {
        $batch = self::batchSize();

        do {
            $deleted = $this->transactions->run(function () use ($learner, $cutoff, $table, $scope, $batch): ?int {
                if (! $this->lockLearner($learner, $cutoff)) {
                    return null;
                }

                $ids = DB::table($table)->where($scope)->orderBy('id')->limit($batch)->pluck('id')->all();

                return $ids === [] ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
            });

            if ($deleted === null) {
                return false;
            }

            $result->erased[$table] += $deleted;
        } while ($deleted === $batch);

        return true;
    }

    /**
     * R4: rebuilds the mastery projection of every concept that had evidence
     * at the departed institute from the child's remaining evidence,
     * restates the remaining evidence rows' states, and deletes the departed
     * institute's evidence, all in one transaction.
     */
    private function masteryAndEvidence(DepartedLearner $learner, CarbonInterface $cutoff, ErasureResult $result): bool
    {
        $outcome = $this->transactions->run(function () use ($learner, $cutoff): ?array {
            if (! DB::table('learning_profiles')->where('student_user_id', $learner->studentId)->exists()) {
                return [['recomputed' => 0, 'removed' => 0, 'evidence_restated' => 0], 0];
            }

            // W0: the profile FOR UPDATE, and this transaction's one instant written back to it.
            $now = $this->locks->profile($learner->studentId);

            if (! $this->departure->stillDue($learner, $cutoff)) {
                return null;
            }

            [$projection, $erasedIds, $concepts, $restated] = $this->refold($learner);
            $stamp = LearnerClock::stamp($now);
            $counts = ['recomputed' => 0, 'removed' => 0, 'evidence_restated' => 0];

            // Ascending concept, the learner chain's order for mastery rows.
            foreach ($concepts as $conceptId) {
                $mastery = DB::table('learning_concept_mastery')->where('student_user_id', $learner->studentId)->where('learning_concept_id', $conceptId);

                if (! isset($projection[$conceptId])) {
                    $counts['removed'] += $mastery->delete();

                    continue;
                }

                $row = $projection[$conceptId];
                $counts['recomputed'] += $mastery->update([
                    'state' => $row['state'],
                    'consecutive_failed' => $row['consecutive_failed'],
                    'rounds_passed' => $row['rounds_passed'],
                    'rounds_failed' => $row['rounds_failed'],
                    'provisional_on' => $row['provisional_on'],
                    'mastered_on' => $row['mastered_on'],
                    'review_due_on' => $row['review_due_on'],
                    'last_evidence_id' => $row['last_evidence_id'],
                    'last_evidence_at' => $row['last_evidence_at'],
                    'updated_at' => $stamp,
                ]);
            }

            foreach ($restated as $id => [$from, $to]) {
                $counts['evidence_restated'] += DB::table('learning_concept_evidence')->where('id', $id)->update(['from_state' => $from, 'to_state' => $to]);
            }

            $deleted = 0;

            foreach (array_chunk($erasedIds, self::batchSize()) as $ids) {
                $deleted += DB::table('learning_concept_evidence')->whereIn('id', $ids)->delete();
            }

            return [$counts, $deleted];
        });

        if ($outcome === null) {
            return false;
        }

        [$result->mastery, $result->erased['learning_concept_evidence']] = $outcome;
        $result->erased['learning_concept_mastery'] = $result->mastery['removed'];

        return true;
    }

    /**
     * The projection of the child's remaining evidence for every concept
     * that has evidence in scope, and the restated states of the remaining
     * rows whose recorded states differ from that fold: [projection by
     * concept, evidence ids in scope, affected concepts (ascending),
     * evidence id => [from_state, to_state]].
     *
     * @return array{0: array<string, array<string, mixed>>, 1: list<string>, 2: list<string>, 3: array<string, array{0: string|null, 1: string}>}
     */
    private function refold(DepartedLearner $learner): array
    {
        $inScope = DB::table('learning_concept_evidence')
            ->where('student_user_id', $learner->studentId)
            ->whereIn('learning_run_id', $this->runIds($learner))
            ->orderBy('id')
            ->get(['id', 'learning_concept_id']);
        $concepts = $inScope->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->unique()->sort()->values()->all();

        if ($concepts === []) {
            return [[], [], [], []];
        }

        $remaining = DB::table('learning_concept_evidence')
            ->where('student_user_id', $learner->studentId)
            ->whereIn('learning_concept_id', $concepts)
            ->where(fn (Builder $query) => $query->whereNull('learning_run_id')->orWhereNotIn('learning_run_id', $this->runIds($learner)))
            ->get(['id', 'learning_concept_id', 'passed', 'local_date', 'occurred_at', 'from_state', 'to_state'])
            ->map(fn (object $row): array => (array) $row)
            ->all();
        $struggleAfter = (int) config('vth.learning.struggle_after_failed_rounds');
        $reviewDelay = (int) config('vth.learning.review_delay_days');
        $projection = MasteryMachine::fold($remaining, $struggleAfter, $reviewDelay);

        // The same order as the fold, one concept at a time, to restate each row's before and after states.
        usort($remaining, fn (array $a, array $b): int => [self::instant($a['occurred_at']), (string) $a['id']] <=> [self::instant($b['occurred_at']), (string) $b['id']]);
        $running = [];
        $restated = [];

        foreach ($remaining as $row) {
            $conceptId = (string) $row['learning_concept_id'];
            $prior = $running[$conceptId] ?? null;
            $next = MasteryMachine::apply($prior, (bool) $row['passed'], substr((string) $row['local_date'], 0, 10), $struggleAfter, $reviewDelay);
            $running[$conceptId] = $next;
            $from = $prior['state'] ?? null;

            if ($row['from_state'] !== $from || $row['to_state'] !== $next['state']) {
                $restated[(string) $row['id']] = [$from, $next['state']];
            }
        }

        return [$projection, $inScope->pluck('id')->map(fn (mixed $id): string => (string) $id)->all(), $concepts, $restated];
    }

    /**
     * Paper sheets and their marks, in institute-chain transactions (§3.8):
     * membership S → enrolments S → assessments S → sheets X → marks.
     */
    private function sweepPaper(DepartedLearner $learner, CarbonInterface $cutoff, ErasureResult $result): bool
    {
        // A sheet has at most vth.assessment.items_max marks, so a batch of sheets deletes at most about one batch of rows.
        $sheetsPerBatch = max(1, intdiv(self::batchSize(), max(1, (int) config('vth.assessment.items_max'))));
        $scope = $this->paperScopes($learner)['assessment_paper_sheets'];

        do {
            $deleted = $this->transactions->run(function () use ($learner, $cutoff, $scope, $sheetsPerBatch): ?array {
                if (! $this->departure->stillDue($learner, $cutoff)) {
                    return null;
                }

                $rows = DB::table('assessment_paper_sheets')->where($scope)->orderBy('id')->limit($sheetsPerBatch)->get(['id', 'assessment_id']);

                if ($rows->isEmpty()) {
                    return [0, 0];
                }

                $ids = $rows->pluck('id')->all();
                DB::table('assessments')->whereIn('id', $rows->pluck('assessment_id')->unique()->sort()->values()->all())->orderBy('id')->sharedLock()->get(['id']);
                DB::table('assessment_paper_sheets')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
                $marks = DB::table('assessment_paper_marks')->whereIn('assessment_paper_sheet_id', $ids)->delete();

                return [$marks, DB::table('assessment_paper_sheets')->whereIn('id', $ids)->delete()];
            });

            if ($deleted === null) {
                return false;
            }

            $result->erased['assessment_paper_marks'] += $deleted[0];
            $result->erased['assessment_paper_sheets'] += $deleted[1];
        } while ($deleted[1] === $sheetsPerBatch);

        return true;
    }

    /**
     * R7: deletes the child's profile when no learner row of any institute
     * remains and no enrolment is live anywhere.
     */
    private function removeEmptyProfile(string $studentId): bool
    {
        return $this->transactions->run(function () use ($studentId): bool {
            if (DB::table('learning_profiles')->where('student_user_id', $studentId)->lockForUpdate()->first(['student_user_id']) === null) {
                return false;
            }

            $live = DB::table('student_enrollments')->where('student_user_id', $studentId)->whereIn('status', EnrollmentStatus::liveValues())->sharedLock()->exists();

            if ($live) {
                return false;
            }

            foreach (self::LEARNER_ORDER as $table) {
                if (DB::table($table)->where('student_user_id', $studentId)->exists()) {
                    return false;
                }
            }

            return DB::table('learning_profiles')->where('student_user_id', $studentId)->delete() === 1;
        });
    }

    /**
     * W0's first step for the erasure: the profile FOR UPDATE (when the
     * child has one; no learner row can exist without it), then the
     * departure re-check.
     */
    private function lockLearner(DepartedLearner $learner, CarbonInterface $cutoff): bool
    {
        DB::table('learning_profiles')->where('student_user_id', $learner->studentId)->lockForUpdate()->first(['student_user_id']);

        return $this->departure->stillDue($learner, $cutoff);
    }

    /**
     * The in-scope rows of each learner table, in the reserved order (R2).
     *
     * @return array<string, Closure(Builder): mixed>
     */
    private function scopes(DepartedLearner $learner): array
    {
        $student = $learner->studentId;
        $byRun = fn (Builder $query) => $query->where('student_user_id', $student)->whereIn('learning_run_id', $this->runIds($learner));

        return [
            'learning_misconception_observations' => $byRun,
            'learning_badge_awards' => $byRun,
            'learning_star_events' => fn (Builder $query) => $query->where('student_user_id', $student)->where(fn (Builder $any) => $any
                ->whereIn('learning_run_id', $this->runIds($learner))
                ->orWhereIn('learning_remediation_id', $this->remediationIds($learner))
                ->orWhereIn('learning_concept_evidence_id', DB::table('learning_concept_evidence')->select('id')->where('student_user_id', $student)->whereIn('learning_run_id', $this->runIds($learner)))
                ->orWhereIn('learning_response_id', DB::table('learning_responses')->select('id')->where('student_user_id', $student)->whereIn('learning_run_id', $this->runIds($learner)))),
            'learning_remediation_steps' => fn (Builder $query) => $query->where('student_user_id', $student)->where(fn (Builder $any) => $any
                ->whereIn('learning_remediation_id', $this->remediationIds($learner))
                ->orWhereIn('learning_run_id', $this->runIds($learner))),
            'learning_concept_mastery' => fn (Builder $query) => $query->whereRaw('1 = 0'),
            'learning_concept_evidence' => $byRun,
            'learning_confusions' => $byRun,
            'learning_responses' => $byRun,
            'learning_run_questions' => $byRun,
            'learning_runs' => $this->runScope($learner),
            'learning_remediations' => fn (Builder $query) => $query->where('student_user_id', $student)->whereIn('student_enrollment_id', $learner->enrollmentIds),
            'assessment_answers' => fn (Builder $query) => $query->where('student_user_id', $student)->whereIn('assessment_attempt_id', DB::table('assessment_attempts')->select('id')
                ->where('student_user_id', $student)->whereIn('student_enrollment_id', $learner->enrollmentIds)),
            'assessment_attempts' => fn (Builder $query) => $query->where('student_user_id', $student)->whereIn('student_enrollment_id', $learner->enrollmentIds),
        ];
    }

    /**
     * @return array<string, Closure(Builder): mixed>
     */
    private function paperScopes(DepartedLearner $learner): array
    {
        $sheets = fn (Builder $query) => $query->where('student_user_id', $learner->studentId)->whereIn('student_enrollment_id', $learner->enrollmentIds);

        return [
            'assessment_paper_marks' => fn (Builder $query) => $query->whereIn('assessment_paper_sheet_id', DB::table('assessment_paper_sheets')->select('id')->where($sheets)),
            'assessment_paper_sheets' => $sheets,
        ];
    }

    /**
     * The child's runs in scope: of the departed enrolments, or of a walk of
     * them.
     *
     * @return Closure(Builder): mixed
     */
    private function runScope(DepartedLearner $learner): Closure
    {
        return fn (Builder $query) => $query->where('student_user_id', $learner->studentId)->where(fn (Builder $any) => $any
            ->whereIn('student_enrollment_id', $learner->enrollmentIds)
            ->orWhereIn('learning_remediation_id', $this->remediationIds($learner)));
    }

    private function runIds(DepartedLearner $learner): Builder
    {
        return DB::table('learning_runs')->select('id')->where($this->runScope($learner));
    }

    private function remediationIds(DepartedLearner $learner): Builder
    {
        return DB::table('learning_remediations')->select('id')->where('student_user_id', $learner->studentId)->whereIn('student_enrollment_id', $learner->enrollmentIds);
    }

    private function record(DepartedLearner $learner, ErasureResult $result): void
    {
        $this->audit->record('learning.history_erased', null, 'user', $learner->studentId, [
            'erased_counts' => $result->erased,
            'mastery_counts' => $result->mastery,
            'erasure_outcome' => $result->outcome,
            'profile_removed' => $result->profileRemoved,
        ], $learner->instituteId);
    }

    private static function batchSize(): int
    {
        return max(1, (int) config('vth.retention.erasure_batch_size'));
    }

    private static function instant(mixed $value): string
    {
        $value = (string) $value;

        return str_contains($value, '.') ? str_pad($value, 26, '0') : $value.'.000000';
    }
}

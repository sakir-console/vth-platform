<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerDelivery;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\RewardLedger;
use App\Modules\Learning\Support\RoundDraw;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunGuard;
use App\Modules\Learning\Support\RunTransitions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * L8, "Got it? Then show me" (spec §6.4). State-idempotent through the
 * round number the client expects to open; the first matching row wins:
 *
 * - an unusable run → 409 learning_run.unavailable;
 * - that round already exists, or the run is completed → the run as it is;
 * - neither the next round nor an explaining run → 409 invalid_step;
 * - a question-less lesson before its minimum reading time → 409
 *   invalid_step; after it the run completes as `read` and earns its
 *   rewards;
 * - no round left → 409 invalid_step;
 * - otherwise the next round is drawn (RoundDraw) and the run is checking.
 */
final class StartCheckRound
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly RunGuard $guard,
        private readonly OpenRuns $openRuns,
        private readonly LearnerDelivery $delivery,
        private readonly RewardLedger $ledger,
    ) {}

    /**
     * @return array{run: LearningRun, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $runId, int $roundNumber, string $locale): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $instituteId, $runId, $roundNumber, $locale): mixed {
            $run = $this->guard->lock($student->id, $instituteId, $current, $runId);
            $refusal = $this->guard->usability($run, $current, $now);

            if ($refusal !== null) {
                return $refusal;
            }

            $used = $run->round_number;
            $status = $run->status->value;
            $done = ['run' => $run, 'now' => $now, 'enrollment' => $current];

            if ($roundNumber <= $used || $status === 'completed') {
                return $done;
            }

            if ($roundNumber !== $used + 1 || $status !== 'explaining') {
                throw RunGuard::invalidStep($run);
            }

            $content = RunContent::load($run, $locale);

            if (! $content->hasQuestions() && $roundNumber === 1) {
                $delivery = $this->delivery->deliver($run, $content->version, $content->snapshot, $locale);
                $elapsed = ((float) $now->format('U.u') - (float) $run->started_at->format('U.u')) * 1000;

                if ($elapsed < LearnerDelivery::readMinMs($delivery)) {
                    throw RunGuard::invalidStep($run);
                }

                RunTransitions::complete($run->id, 'read', $now);
                $completed = LearningRun::query()->findOrFail($run->id);
                $this->ledger->afterCompletion($completed, $now);

                return [...$done, 'run' => LearningRun::query()->findOrFail($run->id)];
            }

            if ($used >= $run->max_rounds) {
                throw RunGuard::invalidStep($run);
            }

            $this->draw($run, $content, $current, $now, $used + 1);

            return [...$done, 'run' => LearningRun::query()->findOrFail($run->id)];
        });
    }

    /**
     * Draws round $round of a run and sets it checking (also used by L5 and
     * L13 for the first round of a check-only run). The inputs are the
     * student's own L3, L4 and L5 rows, read plainly under the profile lock.
     */
    public function draw(LearningRun $run, RunContent $content, StudentEnrollment $current, CarbonImmutable $now, int $round): void
    {
        $studentId = $run->student_user_id;
        $date = RunTransitions::date($now);
        $pool = array_map(fn (array $question): array => [
            'id' => $question['id'],
            'lineage_id' => $question['lineage_id'],
            'position' => $question['position'],
        ], $content->pool());

        $drawnInRun = DB::table('learning_run_questions')->where('learning_run_id', $run->id)->pluck('content_check_question_id')
            ->map(fn (mixed $id): string => (string) $id)->all();
        $revealed = DB::table('learning_run_questions as q')
            ->join('learning_runs as r', 'r.id', '=', 'q.learning_run_id')
            ->where('q.student_user_id', $studentId)
            ->where('r.status', 'completed')
            ->whereIn('r.kind', ['lesson', 'review', 'practice'])
            ->distinct()
            ->pluck('q.question_lineage_id')
            ->map(fn (mixed $id): string => (string) $id)->all();
        $answeredToday = DB::table('learning_responses')->where('student_user_id', $studentId)->where('answered_on', $date)
            ->distinct()->pluck('question_lineage_id')->map(fn (mixed $id): string => (string) $id)->all();
        $lastAnsweredAt = DB::table('learning_responses')->where('student_user_id', $studentId)
            ->groupBy('question_lineage_id')->selectRaw('question_lineage_id, max(occurred_at) as at')
            ->pluck('at', 'question_lineage_id')->map(fn (mixed $at): string => (string) $at)->all();
        $size = (int) config(match ($run->kind->value) {
            'probe' => 'vth.learning.probe_size',
            'practice' => 'vth.practice.round_size',
            default => 'vth.learning.round_size',
        });
        $preferred = $run->focus_misconception_id === null || $pool === [] ? [] : DB::table('content_check_misconception_links as l')
            ->join('content_check_questions as q', 'q.id', '=', 'l.content_check_question_id')
            ->where('l.content_version_id', $run->content_version_id)
            ->where('l.learning_misconception_id', $run->focus_misconception_id)
            ->whereIn('l.content_check_question_id', array_column($pool, 'id'))
            ->distinct()
            ->pluck('q.lineage_id')
            ->map(fn (mixed $id): string => (string) $id)->all();

        $selected = RoundDraw::select(
            $pool,
            $this->openRuns->openElsewhere($studentId, $current, $now, $run->id),
            $drawnInRun,
            $revealed,
            $answeredToday,
            $lastAnsweredAt,
            $size,
            $preferred,
        );

        $stamp = LearnerClock::stamp($now);

        foreach ($selected as $index => $questionId) {
            $question = $content->question($questionId) ?? [];

            DB::table('learning_run_questions')->insert([
                'id' => strtolower((string) Str::ulid()),
                'learning_run_id' => $run->id,
                'student_user_id' => $studentId,
                'content_version_id' => $run->content_version_id,
                'round_number' => $round,
                'position' => $index + 1,
                'content_check_question_id' => $questionId,
                'question_type' => $question['type'],
                'question_lineage_id' => $question['lineage_id'],
                'learning_concept_id' => $question['learning_concept_id'],
                'created_at' => $stamp,
            ]);
        }

        RunTransitions::touch($run->id, $now, ['round_number' => $round, 'status' => 'checking']);
    }
}

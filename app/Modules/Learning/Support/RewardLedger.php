<?php

namespace App\Modules\Learning\Support;

use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes stars and badges (D-193…D-195, spec §6.14) inside the learner
 * transaction that earns them, last, from that transaction's one instant
 * (`local_date` = its Asia/Dhaka date, `occurred_at` = `$now`). It reads the
 * student's own star, badge, study-date and mastery rows with plain reads,
 * which are exact under the profile lock, applies the pure RewardRules and
 * inserts what they return; the uniques of learning_star_events and
 * learning_badge_awards are only backstops.
 *
 * - afterAnswer(): L9, after the round outcome and the walk step;
 * - afterCompletion(): L8 when it completes a question-less lesson as `read`;
 * - afterWalkResolved(): L13 when its advance() resolves a walk
 *   `foundation_fixed` without a run in the transaction (star 5 and the
 *   badges, on the run of the walk's latest `learn_passed` step; no study
 *   day, nothing was answered or completed).
 */
final class RewardLedger
{
    /**
     * @param  object{id: string, is_correct: bool|int, is_evidence: bool|int, question_lineage_id: string, answered_on: string}  $response
     * @param  list<array{id: string, concept_id: string, passed: bool, from_state: string|null, to_state: string}>  $newEvidence
     */
    public function afterAnswer(LearningRun $run, object $response, array $newEvidence, CarbonImmutable $now): void
    {
        $this->award($run, [
            'id' => (string) $response->id,
            'correct' => (bool) $response->is_correct,
            'evidence' => (bool) $response->is_evidence,
            'lineage_id' => (string) $response->question_lineage_id,
        ], $newEvidence, $now, true);
    }

    public function afterCompletion(LearningRun $run, CarbonImmutable $now): void
    {
        $this->award($run, null, [], $now, true);
    }

    public function afterWalkResolved(LearningRemediation $walk, CarbonImmutable $now): void
    {
        $runId = DB::table('learning_remediation_steps')
            ->where('learning_remediation_id', $walk->id)
            ->where('outcome', 'learn_passed')
            ->orderByDesc('seq')
            ->value('learning_run_id');

        if ($runId === null) {
            return;
        }

        $run = LearningRun::query()->findOrFail((string) $runId);
        $walkFacts = ['id' => $walk->id, 'root_concept_id' => $walk->root_learning_concept_id, 'resolution' => 'foundation_fixed'];

        $this->write($run, null, [], $walkFacts, $now, false, false);
    }

    /**
     * @param  array{id: string, correct: bool, evidence: bool, lineage_id: string}|null  $response
     * @param  list<array{id: string, concept_id: string, passed: bool, from_state: string|null, to_state: string}>  $newEvidence
     */
    private function award(LearningRun $run, ?array $response, array $newEvidence, CarbonImmutable $now, bool $streak): void
    {
        $fresh = LearningRun::query()->findOrFail($run->id);
        $stamp = LearnerClock::stamp($now);
        $completed = $fresh->status->value === 'completed' && $fresh->ended_at !== null && LearnerClock::stamp($fresh->ended_at) === $stamp;
        $walk = null;

        if ($fresh->learning_remediation_id !== null) {
            $row = DB::table('learning_remediations')->where('id', $fresh->learning_remediation_id)->first();

            if ($row !== null) {
                $endedNow = $row->status === 'resolved' && $row->ended_at !== null && LearnerClock::stamp(LearnerTime::instant($row->ended_at)) === $stamp;
                $walk = ['id' => (string) $row->id, 'root_concept_id' => (string) $row->root_learning_concept_id, 'resolution' => $endedNow ? (string) $row->resolution : null];
            }
        }

        $this->write($fresh, $response, $newEvidence, $walk, $now, $completed, $streak);
    }

    /**
     * @param  array{id: string, correct: bool, evidence: bool, lineage_id: string}|null  $response
     * @param  list<array{id: string, concept_id: string, passed: bool, from_state: string|null, to_state: string}>  $newEvidence
     * @param  array{id: string, root_concept_id: string, resolution: string|null}|null  $walk
     */
    private function write(LearningRun $run, ?array $response, array $newEvidence, ?array $walk, CarbonImmutable $now, bool $completed, bool $streak): void
    {
        $studentId = $run->student_user_id;
        $stamp = LearnerClock::stamp($now);
        $date = LearnerClock::dateOf($now, (string) config('vth.learning.timezone'));
        $existing = DB::table('learning_star_events')->where('student_user_id', $studentId)->get(['reason', 'award_ref', 'learning_concept_id', 'local_date']);
        $refs = fn (string $reason): array => $existing->where('reason', $reason)->pluck('award_ref')->map(fn (mixed $ref): string => (string) $ref)->values()->all();

        $stars = RewardRules::stars(
            array_map('intval', (array) config('vth.learning.rewards')),
            $response,
            [
                'id' => $run->id,
                'kind' => $run->kind->value,
                'content_id' => $run->content_id,
                'content_kind' => (string) DB::table('contents')->where('id', $run->content_id)->value('kind'),
                'completed' => $completed,
                'outcome' => $run->outcome?->value,
                'focus_concept_id' => $run->focus_learning_concept_id,
            ],
            $newEvidence,
            $walk,
            [
                'answer_lineages' => $refs('correct_answer'),
                'lesson_contents' => $refs('lesson_finished'),
                'review_concepts_today' => $existing->where('reason', 'review_passed')
                    ->filter(fn (object $star): bool => substr((string) $star->local_date, 0, 10) === $date)
                    ->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->values()->all(),
                'mastered_concepts' => $refs('concept_mastered'),
                'walk_roots' => $refs('foundation_fixed'),
            ],
        );

        foreach ($stars as $star) {
            DB::table('learning_star_events')->insert([
                'id' => strtolower((string) Str::ulid()),
                'student_user_id' => $studentId,
                'learning_run_id' => $run->id,
                'subject_id' => $run->subject_id,
                ...$star,
                'local_date' => $date,
                'occurred_at' => $stamp,
            ]);
        }

        $counts = DB::table('learning_star_events')->where('student_user_id', $studentId)->groupBy('reason')->selectRaw('reason, count(*) as total')
            ->pluck('total', 'reason')->map(fn (mixed $count): int => (int) $count)->all();
        $earned = DB::table('learning_badge_awards')->where('student_user_id', $studentId)->get(['badge_key', 'instance_key']);
        $newlyMastered = array_values(array_unique(array_map(
            fn (array $evidence): string => $evidence['concept_id'],
            array_filter($newEvidence, fn (array $evidence): bool => $evidence['to_state'] === 'mastered' && $evidence['from_state'] !== 'mastered'),
        )));

        $badges = RewardRules::badges(
            $counts,
            array_column($stars, 'reason'),
            [
                'keys' => $earned->pluck('badge_key')->map(fn (mixed $key): string => (string) $key)->values()->all(),
                'topics' => $earned->whereNotNull('instance_key')->pluck('instance_key')->map(fn (mixed $key): string => (string) $key)->values()->all(),
            ],
            $this->topics($run, $newlyMastered),
            $newlyMastered === [] ? [] : DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->where('state', 'mastered')
                ->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->values()->all(),
            $streak ? $this->streak($run, $response, $completed, $date) : null,
        );

        foreach ($badges as $badge) {
            DB::table('learning_badge_awards')->insert([
                'id' => strtolower((string) Str::ulid()),
                'student_user_id' => $studentId,
                'learning_run_id' => $run->id,
                'subject_id' => $run->subject_id,
                ...$badge,
                'local_date' => $date,
                'occurred_at' => $stamp,
            ]);
        }
    }

    /**
     * The topics of the run's curriculum version that introduce a concept
     * mastered in this transaction.
     *
     * @param  list<string>  $conceptIds
     * @return list<array{lineage_id: string, curriculum_version_id: string, concepts: list<string>}>
     */
    private function topics(LearningRun $run, array $conceptIds): array
    {
        if ($conceptIds === []) {
            return [];
        }

        $version = VersionConcepts::load($run->curriculum_version_id);
        $topics = [];

        foreach ($conceptIds as $conceptId) {
            $topic = $version->introducingTopic($conceptId);

            if ($topic !== null) {
                $topics[$topic['lineage_id']] = ['lineage_id' => $topic['lineage_id'], 'curriculum_version_id' => $version->versionId, 'concepts' => $topic['introduces']];
            }
        }

        return array_values($topics);
    }

    /**
     * Whether this transaction made its date a study day for the first
     * time, and the current streak with it (D-195).
     *
     * @param  array{id: string, correct: bool, evidence: bool, lineage_id: string}|null  $response
     * @return array{first_study_today: bool, current: int}|null
     */
    private function streak(LearningRun $run, ?array $response, bool $completed, string $date): ?array
    {
        if ($response === null && ! $completed) {
            return null;
        }

        $studentId = $run->student_user_id;
        $earlierAnswer = DB::table('learning_responses')->where('student_user_id', $studentId)->where('answered_on', $date)
            ->when($response !== null, fn ($query) => $query->where('id', '<>', $response['id']))
            ->exists();
        $earlierRun = DB::table('learning_runs')->where('student_user_id', $studentId)->where('status', 'completed')->where('ended_on', $date)
            ->when($completed, fn ($query) => $query->where('id', '<>', $run->id))
            ->exists();

        if ($earlierAnswer || $earlierRun) {
            return ['first_study_today' => false, 'current' => 0];
        }

        $dates = app(RewardQueries::class)->studyDates($studentId);

        return [
            'first_study_today' => true,
            'current' => StreakCalendar::current($dates, $date, array_map('intval', (array) config('vth.learning.streak_rest_weekdays'))),
        ];
    }
}

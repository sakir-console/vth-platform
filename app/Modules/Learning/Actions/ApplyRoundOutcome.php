<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\MasteryMachine;
use App\Modules\Learning\Support\RoundScorer;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VariantSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Closes a check round inside the answer transaction that answered its
 * last question (spec §6.5 step 8, §6.6):
 *
 * 1. scores the round (RoundScorer: every answer decides the flow, only
 *    evidence answers decide mastery);
 * 2. for each concept with evidence, in ascending concept id: one
 *    append-only evidence row (MasteryMachine::apply over the stored
 *    projection), then the projection row inserted or updated by primary
 *    key (never before its evidence row);
 * 3. the run: passed → completed `passed`; failed with a round left →
 *    re-explained automatically with the next variant (a `check_round`
 *    confusion); otherwise completed `not_yet`;
 * 4. a completed walk run advances its walk (AdvanceRemediation, resolved
 *    lazily: slice B6 owns it and only it creates walk runs).
 *
 * Returns the evidence rows written, for the rewards.
 */
final class ApplyRoundOutcome
{
    /**
     * @return list<array{id: string, concept_id: string, passed: bool, from_state: string|null, to_state: string}>
     */
    public function handle(LearningRun $run, RunContent $content, CarbonImmutable $now): array
    {
        $round = $run->round_number;
        $date = RunTransitions::date($now);
        $stamp = LearnerClock::stamp($now);
        $answers = DB::table('learning_responses')->where('learning_run_id', $run->id)->where('round_number', $round)
            ->get(['learning_concept_id', 'is_correct', 'is_evidence'])
            ->map(fn (object $row): array => ['concept' => (string) $row->learning_concept_id, 'correct' => (bool) $row->is_correct, 'evidence' => (bool) $row->is_evidence])
            ->all();
        $scored = RoundScorer::score($answers, (int) config('vth.learning.pass_numerator'), (int) config('vth.learning.pass_denominator'));

        $evidenceConcepts = array_keys(array_filter($scored['concepts'], fn (array $concept): bool => $concept['evidence_answered'] >= 1));
        sort($evidenceConcepts, SORT_STRING);
        $rows = $evidenceConcepts === [] ? collect() : DB::table('learning_concept_mastery')->where('student_user_id', $run->student_user_id)
            ->whereIn('learning_concept_id', $evidenceConcepts)->orderBy('learning_concept_id')->get()->keyBy('learning_concept_id');
        $written = [];

        foreach ($evidenceConcepts as $conceptId) {
            $counts = $scored['concepts'][$conceptId];
            $row = $rows->get($conceptId);
            $prior = $row === null ? null : [
                'state' => (string) $row->state,
                'consecutive_failed' => (int) $row->consecutive_failed,
                'rounds_passed' => (int) $row->rounds_passed,
                'rounds_failed' => (int) $row->rounds_failed,
                'provisional_on' => $row->provisional_on === null ? null : substr((string) $row->provisional_on, 0, 10),
                'mastered_on' => $row->mastered_on === null ? null : substr((string) $row->mastered_on, 0, 10),
            ];
            $passed = (bool) $counts['evidence_passed'];
            $next = MasteryMachine::apply($prior, $passed, $date, (int) config('vth.learning.struggle_after_failed_rounds'), (int) config('vth.learning.review_delay_days'));
            $evidenceId = strtolower((string) Str::ulid());

            DB::table('learning_concept_evidence')->insert([
                'id' => $evidenceId,
                'student_user_id' => $run->student_user_id,
                'learning_concept_id' => $conceptId,
                'subject_id' => $run->subject_id,
                'source' => 'check_round',
                'learning_run_id' => $run->id,
                'round_number' => $round,
                'answered_count' => $counts['evidence_answered'],
                'correct_count' => $counts['evidence_correct'],
                'passed' => $passed,
                'local_date' => $date,
                'from_state' => $prior['state'] ?? null,
                'to_state' => $next['state'],
                'occurred_at' => $stamp,
            ]);

            $projection = [
                'subject_id' => $run->subject_id,
                'state' => $next['state'],
                'consecutive_failed' => $next['consecutive_failed'],
                'rounds_passed' => $next['rounds_passed'],
                'rounds_failed' => $next['rounds_failed'],
                'provisional_on' => $next['provisional_on'],
                'mastered_on' => $next['mastered_on'],
                'review_due_on' => $next['review_due_on'],
                'last_evidence_id' => $evidenceId,
                'last_evidence_at' => $stamp,
                'updated_at' => $stamp,
            ];

            if ($row === null) {
                DB::table('learning_concept_mastery')->insert([
                    'student_user_id' => $run->student_user_id,
                    'learning_concept_id' => $conceptId,
                    ...$projection,
                    'created_at' => $stamp,
                ]);
            } else {
                DB::table('learning_concept_mastery')->where('student_user_id', $run->student_user_id)->where('learning_concept_id', $conceptId)->update($projection);
            }

            $written[] = ['id' => $evidenceId, 'concept_id' => $conceptId, 'passed' => $passed, 'from_state' => $prior['state'] ?? null, 'to_state' => $next['state']];
        }

        if ($scored['passed']) {
            RunTransitions::complete($run->id, 'passed', $now);
        } elseif ($round < $run->max_rounds && $run->mode->value === 'full' && $run->current_variant !== null) {
            $from = $run->current_variant->value;
            $next = VariantSequence::next($content->available(), $from);

            DB::table('learning_confusions')->insert([
                'id' => strtolower((string) Str::ulid()),
                'learning_run_id' => $run->id,
                'student_user_id' => $run->student_user_id,
                'content_version_id' => $run->content_version_id,
                'trigger_kind' => 'check_round',
                'from_variant' => $from,
                'to_variant' => $next,
                'block_lineage_id' => null,
                'request_key' => null,
                'occurred_at' => $stamp,
            ]);

            RunTransitions::touch($run->id, $now, [
                'status' => 'explaining',
                'current_variant' => $next,
                'variants_seen_mask' => $run->variants_seen_mask | VariantSequence::bit($next),
            ]);
        } else {
            RunTransitions::complete($run->id, 'not_yet', $now);
        }

        $fresh = LearningRun::query()->findOrFail($run->id);

        if ($fresh->learning_remediation_id !== null && $fresh->status->value === 'completed') {
            app(AdvanceRemediation::class)->afterRun($fresh);
        }

        return $written;
    }
}

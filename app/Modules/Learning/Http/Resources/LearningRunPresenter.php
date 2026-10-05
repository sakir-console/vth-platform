<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\FoundationOffers;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerDelivery;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\LearnerTime;
use App\Modules\Learning\Support\NextStepResolver;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\RewardQueries;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\VariantSequence;
use App\Modules\Learning\Support\VersionConcepts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * LearningRunState and LearningRun (spec §6.3–§6.5, §8.1, §9.1), one rule
 * for every response that carries a run (L4–L9, L13 and every replay).
 *
 * - An open run that can no longer be answered is presented as `expired`
 *   with its reason (RunUsability).
 * - `round` is the open round while checking; for completed and expired
 *   runs the last round, only on the Asia/Dhaka date the run ended (or last
 *   moved); otherwise null.
 * - `review` (the answers and explanations) only for a completed lesson,
 *   review or (Phase 5) practice run, on the date it ended, without the questions whose lineage
 *   waits unanswered in another open, usable run of the child
 *   (`review_withheld`); probes never reveal.
 * - `result` for completed runs: the outcome, the concept states before and
 *   after, the next step and the rewards of the run up to its end.
 * - A withdrawn pinned version sends none of its texts or answers.
 * - `lesson` (LearningRun only): the delivery of the variants seen so far,
 *   with L10 media URLs and `document_sha256: null` (D-171).
 *
 * The presenting instant is the write transaction's `$now`, or now() on a
 * read; every date comes from it.
 */
final class LearningRunPresenter
{
    /** @var array<string, array<string, mixed>> */
    private array $deliveries = [];

    public function __construct(
        private readonly OpenRuns $openRuns,
        private readonly LearnerScope $scope,
        private readonly LearnerDelivery $delivery,
        private readonly NextStepResolver $next,
        private readonly FoundationOffers $offers,
        private readonly RewardQueries $rewards,
        private readonly BadgePresenter $badges,
        private readonly CheckRoundPresenter $rounds,
        private readonly ConceptRefPresenter $refs,
    ) {}

    /**
     * A LearningRun: the state plus the lesson delivery.
     *
     * @return array<string, mixed>
     */
    public function run(LearningRun $run, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $content = RunContent::load($run, $locale);
        $state = $this->build($run, $content, $current, $instant, $locale);
        $lesson = null;

        if ($run->mode->value === 'full' && ! $content->withdrawn()) {
            $lesson = LearnerDelivery::seen($this->deliver($run, $content, $locale), $state['variants_seen']);
        }

        return [...$state, 'lesson' => $lesson];
    }

    /**
     * A LearningRunState.
     *
     * @return array<string, mixed>
     */
    public function state(LearningRun $run, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        return $this->build($run, RunContent::load($run, $locale), $current, $instant, $locale);
    }

    /**
     * One delivered variant (blocks and deck) of the run's pinned version,
     * or null when the version is withdrawn or the variant is empty.
     *
     * @return array<string, mixed>|null
     */
    public function variant(LearningRun $run, ?string $variant, string $locale): ?array
    {
        $content = RunContent::load($run, $locale);

        if ($variant === null || $content->withdrawn()) {
            return null;
        }

        return LearnerDelivery::variant($this->deliver($run, $content, $locale), $variant);
    }

    /**
     * A ConfusionResult: the run's state and the delivered variant the
     * confusion moved to (also on a replay after a later tap).
     *
     * @return array<string, mixed>
     */
    public function confusion(LearningRun $run, string $toVariant, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        return [
            'run' => $this->state($run, $current, $instant, $locale),
            'variant' => $this->variant($run, $toVariant, $locale),
        ];
    }

    /**
     * An AnswerResult: the answered question with the child's answer, the
     * run's state, the current variant exactly when the run is explaining
     * again, and what this answer's transaction earned.
     *
     * @return array<string, mixed>
     */
    public function answer(LearningRun $run, string $responseId, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $response = DB::table('learning_responses')->where('id', $responseId)->first();
        $drawn = DB::table('learning_run_questions')->where('id', $response->learning_run_question_id)->first();
        $state = $this->state($run, $current, $instant, $locale);
        $at = (string) $response->occurred_at;

        return [
            'question' => $this->rounds->question($drawn, $response, RunContent::load($run, $locale)),
            'run' => $state,
            'variant' => $state['status'] === 'explaining' ? $this->variant($run, $run->current_variant?->value, $locale) : null,
            'rewards' => $this->rewards($run->id, $at, $at, $locale),
        ];
    }

    /**
     * A RewardDelta of the stars and badges of one run with an instant in
     * [from, to].
     *
     * @return array<string, mixed>
     */
    public function rewards(string $runId, string $from, string $to, string $locale): array
    {
        return $this->badges->delta($this->rewards->ofRun($runId, $from, $to), $locale);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(LearningRun $run, RunContent $content, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $timezone = (string) config('vth.learning.timezone');
        $today = LearnerClock::dateOf($instant, $timezone);
        $stored = $run->status->value;
        $open = in_array($stored, ['explaining', 'checking'], true);
        $reason = $open ? $this->openRuns->reason($run, $current, $instant) : null;
        $status = $reason !== null ? 'expired' : $stored;
        $withdrawn = $content->withdrawn();
        $full = $run->mode->value === 'full';
        $classSubject = ClassSubject::query()->with('subject')->find($run->class_subject_id);

        $available = $full && ! $withdrawn ? $content->available() : [];
        $currentVariant = $withdrawn ? null : $run->current_variant?->value;
        $seen = $withdrawn ? [] : VariantSequence::seen($run->variants_seen_mask);
        $allSeen = $full && ! $withdrawn && VariantSequence::allSeen($available, $run->variants_seen_mask, $run->explain_again_count);
        $hasQuestions = $content->hasQuestions();

        $drawn = DB::table('learning_run_questions')->where('learning_run_id', $run->id)->orderBy('round_number')->orderBy('position')->get();
        $responses = DB::table('learning_responses')->where('learning_run_id', $run->id)->get()->keyBy('learning_run_question_id')->all();

        return [
            'id' => $run->id,
            'kind' => $run->kind->value,
            'mode' => $run->mode->value,
            'status' => $status,
            'outcome' => $run->outcome?->value,
            'closed_reason' => $reason ?? $run->closed_reason?->value,
            'class_subject_id' => $run->class_subject_id,
            'subject' => $classSubject === null ? null : AcademicPresenter::subject($classSubject->subject),
            'content_id' => $run->content_id,
            'title' => $withdrawn ? '' : $content->title(),
            'lang' => $content->locale,
            'focus_concept' => $this->refs->ref($run->curriculum_version_id, $run->focus_learning_concept_id, $locale),
            'focus_misconception' => $this->refs->misconception($run->curriculum_version_id, $run->focus_misconception_id, $locale),
            'remediation_id' => $run->learning_remediation_id,
            'content_withdrawn' => $withdrawn,
            'available_variants' => $available,
            'current_variant' => $currentVariant,
            'variants_seen' => $seen,
            'next_variant' => $full && ! $withdrawn && $currentVariant !== null ? VariantSequence::next($available, $currentVariant) : null,
            'all_variants_seen' => $allSeen,
            'help' => $status === 'explaining' && $allSeen ? $this->help($run, $content, $classSubject, $current, $locale) : null,
            'has_questions' => $hasQuestions,
            'read_wait_ms' => $status === 'explaining' && ! $hasQuestions && ! $withdrawn ? $this->readWait($run, $content, $instant, $locale) : null,
            'rounds_used' => $run->round_number,
            'max_rounds' => $run->max_rounds,
            'round' => $this->round($run, $status, $content, $drawn->all(), $responses, $today, $timezone),
            'result' => $stored === 'completed' ? $this->result($run, $drawn->all(), $current, $instant, $locale) : null,
            ...$this->review($run, $content, $drawn->all(), $responses, $current, $instant, $today, $timezone),
            'started_at' => LearnerTime::iso($run->started_at),
            'last_activity_at' => LearnerTime::iso($run->last_activity_at),
            'ended_at' => LearnerTime::iso($run->ended_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function deliver(LearningRun $run, RunContent $content, string $locale): array
    {
        return $this->deliveries[$run->id.'|'.$locale] ??= $this->delivery->deliver($run, $content->version, $content->snapshot, $locale);
    }

    /**
     * @return array<string, mixed>
     */
    private function help(LearningRun $run, RunContent $content, ?ClassSubject $classSubject, ?StudentEnrollment $current, string $locale): array
    {
        $curriculum = $classSubject === null ? null : $this->scope->curriculum($classSubject);
        $version = $this->scope->currentVersion($curriculum);

        if ($classSubject !== null && $version !== null) {
            $concepts = VersionConcepts::load($version->id);
            $offered = $this->offers->for($run->student_user_id, $classSubject, $concepts, $content->snapshot['concepts'], $current);

            if ($offered !== []) {
                return ['kind' => 'foundation', 'concept' => $concepts->ref($offered[0], $locale)];
            }
        }

        return ['kind' => 'ask_adult'];
    }

    private function readWait(LearningRun $run, RunContent $content, CarbonImmutable $instant, string $locale): int
    {
        $minimum = LearnerDelivery::readMinMs($this->deliver($run, $content, $locale));
        $elapsed = (int) floor(((float) $instant->format('U.u') - (float) $run->started_at->format('U.u')) * 1000);

        return max(0, $minimum - $elapsed);
    }

    /**
     * @param  list<object>  $drawn
     * @param  array<string, object>  $responses
     * @return array<string, mixed>|null
     */
    private function round(LearningRun $run, string $status, RunContent $content, array $drawn, array $responses, string $today, string $timezone): ?array
    {
        if ($content->withdrawn() || $run->round_number < 1 || $status === 'explaining') {
            return null;
        }

        if ($status !== 'checking') {
            $at = $run->ended_at ?? $run->last_activity_at;

            if (LearnerClock::dateOf($at, $timezone) !== $today) {
                return null;
            }
        }

        $rows = array_values(array_filter($drawn, fn (object $row): bool => (int) $row->round_number === $run->round_number));

        return $this->rounds->round($run->round_number, $rows, $responses, $content);
    }

    /**
     * @param  list<object>  $drawn
     * @param  array<string, object>  $responses
     * @return array{review: list<array<string, mixed>>, review_withheld: int}
     */
    private function review(LearningRun $run, RunContent $content, array $drawn, array $responses, ?StudentEnrollment $current, CarbonImmutable $instant, string $today, string $timezone): array
    {
        if ($run->status->value !== 'completed' || ! in_array($run->kind->value, ['lesson', 'review', 'practice'], true) || $content->withdrawn()
            || $run->ended_at === null || LearnerClock::dateOf($run->ended_at, $timezone) !== $today || $drawn === []) {
            return ['review' => [], 'review_withheld' => 0];
        }

        $waiting = array_flip($this->openRuns->openElsewhere($run->student_user_id, $current, $instant, $run->id));
        $review = [];
        $withheld = 0;

        foreach ($drawn as $row) {
            if (isset($waiting[(string) $row->question_lineage_id])) {
                $withheld++;

                continue;
            }

            $review[] = $this->rounds->reviewed($row, $responses[$row->id] ?? null, $content);
        }

        return ['review' => $review, 'review_withheld' => $withheld];
    }

    /**
     * @param  list<object>  $drawn
     * @return array<string, mixed>
     */
    private function result(LearningRun $run, array $drawn, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $evidence = DB::table('learning_concept_evidence')->where('learning_run_id', $run->id)->orderBy('occurred_at')->orderBy('id')->get()->groupBy('learning_concept_id');
        $conceptIds = array_values(array_unique(array_map(fn (object $row): string => (string) $row->learning_concept_id, $drawn)));
        $version = $this->refs->version($run->curriculum_version_id);
        $states = $conceptIds === [] ? [] : DB::table('learning_concept_mastery')->where('student_user_id', $run->student_user_id)
            ->whereIn('learning_concept_id', $conceptIds)->pluck('state', 'learning_concept_id')->all();
        $concepts = [];

        foreach ($version->sort($conceptIds) as $conceptId) {
            $ref = $version->ref($conceptId, $locale);

            if ($ref === null) {
                continue;
            }

            $rows = $evidence->get($conceptId);

            if ($rows !== null && $rows->isNotEmpty()) {
                $concepts[] = [
                    'concept' => $ref,
                    'state_before' => (string) ($rows->first()->from_state ?? 'not_started'),
                    'state_after' => (string) $rows->last()->to_state,
                    'evidence' => true,
                ];

                continue;
            }

            $state = (string) ($states[$conceptId] ?? 'not_started');
            $concepts[] = ['concept' => $ref, 'state_before' => $state, 'state_after' => $state, 'evidence' => false];
        }

        return [
            'outcome' => $run->outcome?->value,
            'concepts' => $concepts,
            'next' => $this->next->after($run, $current, $instant, $locale),
            'rewards' => $this->rewards($run->id, '1970-01-01 00:00:00.000000', LearnerClock::stamp($run->ended_at ?? $instant), $locale),
        ];
    }
}

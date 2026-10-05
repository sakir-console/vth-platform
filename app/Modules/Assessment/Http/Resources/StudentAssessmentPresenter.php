<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentAttempt;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Assessment\Support\AttemptQuestions;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Assessment\Support\StudentAssessmentScope;
use App\Modules\Learning\Http\Resources\ConceptRefPresenter;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\PracticeOffers;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The child's own class checks (spec §8.1 StudentAssessments,
 * StudentAssessmentView, AttemptAnswerResult; D-208, D-227). Never a
 * correctness, an answer, a hint, a feedback, an explanation, a
 * misconception (other than the learner title of a practice offer), an
 * option or item row id beyond the item id, or a lineage: while the check
 * is open the child sees their own questions by shown keys and what they
 * gave; once it ended, "N of M right" only while at least
 * `vth.assessment.items_min` items are not voided (else `result: null`,
 * "handed in") and up to `vth.assessment.result_practice_offers` available
 * practice offers of the check's class subject (none while `learning` is
 * paused for the child).
 */
final class StudentAssessmentPresenter
{
    public function __construct(
        private readonly StudentAssessmentScope $scope,
        private readonly LearnerScope $learner,
        private readonly PracticeOffers $offers,
    ) {}

    /**
     * StudentAssessments (S1): open checks first, then upcoming, then ended
     * ones kept for `vth.assessment.student_ended_days` after they ended;
     * each group by closing date.
     *
     * @return array<string, mixed>
     */
    public function list(string $studentId, string $instituteId): array
    {
        $today = LearnerClock::today();
        $current = $this->learner->currentEnrollment($studentId, $instituteId);

        if ($current === null) {
            return ['today' => $today, 'current_class' => null, 'assessments' => []];
        }

        $assessments = $this->scope->query($current)->get();
        $context = $this->context($assessments, $studentId);
        $keep = (int) config('vth.assessment.student_ended_days');
        $timezone = (string) config('vth.learning.timezone');
        $rows = [];

        foreach ($assessments as $assessment) {
            $phase = self::phase($assessment, $today);

            if ($phase === 'ended') {
                $ended = $assessment->closed_at !== null ? LearnerClock::dateOf($assessment->closed_at, $timezone) : (string) $assessment->closes_on?->toDateString();

                if (self::days($ended, $today) > $keep) {
                    continue;
                }
            }

            $rows[] = [
                'sort' => [['open' => 0, 'upcoming' => 1, 'ended' => 2][$phase] ?? 3, (string) $assessment->closes_on?->toDateString(), $assessment->id],
                'row' => $this->row($assessment, $context, $today),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return ['today' => $today, 'current_class' => ConceptRefPresenter::learnerClass($current), 'assessments' => array_column($rows, 'row')];
    }

    /**
     * StudentAssessmentView (S2–S5) of one check for the child, at an
     * instant (a write's transaction instant, or now).
     *
     * @return array<string, mixed>
     */
    public function view(Assessment $assessment, string $studentId, StudentEnrollment $current, CarbonInterface $now, bool $learningAllowed, string $locale): array
    {
        $today = LearnerClock::dateOf($now, (string) config('vth.learning.timezone'));
        $context = $this->context([$assessment], $studentId);
        $row = $this->row($assessment, $context, $today);
        $phase = $row['phase'];
        $attempt = $context['attempts'][$assessment->id] ?? null;
        $items = $context['items'][$assessment->id] ?? [];
        $answers = $attempt === null ? [] : ($context['answers'][$attempt->id] ?? []);
        $count = AttemptQuestions::result($items, $context['voided'], $answers);
        $questions = [];

        if ($attempt !== null && $attempt->status->value === 'open' && $phase === 'open') {
            $rows = QuestionBank::load(array_map(fn ($item): string => $item->content_check_question_id, $items));

            foreach ($items as $item) {
                $questions[] = AttemptQuestions::view($attempt->id, $item, $rows[$item->content_check_question_id] ?? null, (bool) ($context['voided'][$item->id] ?? false), $answers[$item->id] ?? null, $locale);
            }
        }

        return [
            'assessment' => $row,
            'attempt' => $attempt === null ? null : self::attemptState($attempt, $phase, $count),
            'questions' => $questions,
            'result' => $row['result'],
            'practice' => $phase === 'ended' && $learningAllowed ? $this->practice($assessment, $studentId, $current, $now, $locale) : [],
        ];
    }

    /**
     * AttemptAnswerResult (S4): the answered question as the child sees it
     * now, and the attempt's state.
     *
     * @return array<string, mixed>
     */
    public function answered(Assessment $assessment, AssessmentAttempt $attempt, string $itemId, CarbonInterface $now, string $locale): array
    {
        $today = LearnerClock::dateOf($now, (string) config('vth.learning.timezone'));
        $context = $this->context([$assessment], $attempt->student_user_id);
        $items = $context['items'][$assessment->id] ?? [];
        $answers = $context['answers'][$attempt->id] ?? [];
        $item = collect($items)->firstWhere('id', $itemId);
        $row = $item === null ? null : (QuestionBank::load([$item->content_check_question_id])[$item->content_check_question_id] ?? null);

        return [
            'question' => $item === null ? null : AttemptQuestions::view($attempt->id, $item, $row, (bool) ($context['voided'][$item->id] ?? false), $answers[$item->id] ?? null, $locale),
            'attempt' => self::attemptState($context['attempts'][$assessment->id] ?? $attempt, self::phase($assessment, $today), AttemptQuestions::result($items, $context['voided'], $answers)),
        ];
    }

    /**
     * @param  array{correct: int, answered: int, total: int}  $count
     * @return array{status: string, ended: bool, answered: int, total: int}
     */
    private static function attemptState(AssessmentAttempt $attempt, string $phase, array $count): array
    {
        return [
            'status' => $attempt->status->value,
            'ended' => $phase === 'ended',
            'answered' => $count['answered'],
            'total' => $count['total'],
        ];
    }

    /**
     * A StudentAssessmentRow.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function row(Assessment $assessment, array $context, string $today): array
    {
        $phase = self::phase($assessment, $today);
        $attempt = $context['attempts'][$assessment->id] ?? null;
        $items = $context['items'][$assessment->id] ?? [];
        $count = $attempt === null ? null : AttemptQuestions::result($items, $context['voided'], $context['answers'][$attempt->id] ?? []);
        $classSubject = $context['classSubjects'][$assessment->class_subject_id] ?? null;

        return [
            'id' => $assessment->id,
            'title' => $assessment->title,
            'subject' => $classSubject === null ? null : AcademicPresenter::subject($classSubject->subject),
            'class_subject_id' => $assessment->class_subject_id,
            'phase' => $phase,
            'opens_on' => (string) $assessment->opens_on?->toDateString(),
            'closes_on' => (string) $assessment->closes_on?->toDateString(),
            'item_count' => $assessment->item_count,
            'attempt' => $attempt === null ? null : ['status' => $attempt->status->value, 'answered' => (int) $count['answered']],
            'result' => $phase === 'ended' && $count !== null && $count['total'] >= (int) config('vth.assessment.items_min') ? $count : null,
        ];
    }

    private static function phase(Assessment $assessment, string $today): string
    {
        return AssessmentPhase::forStudent($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), $today)->value;
    }

    /**
     * The child's attempts, answers, the items and their voided flags, and
     * the class subjects of the checks (a fixed number of queries).
     *
     * @param  iterable<Assessment>  $assessments
     * @return array{attempts: array<string, AssessmentAttempt>, answers: array<string, array<string, object>>, items: array<string, list<AssessmentItem>>, voided: array<string, bool>, classSubjects: array<string, ClassSubject>}
     */
    private function context(iterable $assessments, string $studentId): array
    {
        $assessments = collect($assessments);
        $ids = $assessments->pluck('id')->all();

        if ($ids === []) {
            return ['attempts' => [], 'answers' => [], 'items' => [], 'voided' => [], 'classSubjects' => []];
        }

        $attempts = AssessmentAttempt::query()->whereIn('assessment_id', $ids)->where('student_user_id', $studentId)->get()->keyBy('assessment_id');
        $answers = [];

        if ($attempts->isNotEmpty()) {
            foreach (DB::table('assessment_answers')->whereIn('assessment_attempt_id', $attempts->pluck('id')->all())
                ->get(['assessment_attempt_id', 'assessment_item_id', 'option_id', 'number_value', 'arrangement', 'is_correct']) as $answer) {
                $answers[(string) $answer->assessment_attempt_id][(string) $answer->assessment_item_id] = $answer;
            }
        }

        $items = AssessmentItem::query()->whereIn('assessment_id', $ids)->orderBy('position')->get();
        $classSubjects = ClassSubject::query()->whereIn('id', $assessments->pluck('class_subject_id')->unique()->values()->all())->with('subject')->get()->keyBy('id');

        return [
            'attempts' => $attempts->all(),
            'answers' => $answers,
            'items' => $items->groupBy('assessment_id')->map(fn ($group): array => $group->values()->all())->all(),
            'voided' => AttemptQuestions::voided($items),
            'classSubjects' => $classSubjects->all(),
        ];
    }

    /**
     * Up to `vth.assessment.result_practice_offers` available practice
     * offers of the check's class subject.
     *
     * @return list<array<string, mixed>>
     */
    private function practice(Assessment $assessment, string $studentId, StudentEnrollment $current, CarbonInterface $now, string $locale): array
    {
        $classSubject = $this->learner->classSubjects($current)->first(fn (ClassSubject $candidate): bool => $candidate->id === $assessment->class_subject_id);

        if ($classSubject === null) {
            return [];
        }

        $available = array_values(array_filter(
            $this->offers->forStudent($studentId, $current, [$classSubject], $now, $locale),
            fn (array $offer): bool => $offer['available'],
        ));

        return array_slice($available, 0, (int) config('vth.assessment.result_practice_offers'));
    }

    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime($to.' 00:00:00 UTC') - strtotime($from.' 00:00:00 UTC')) / 86400);
    }
}

<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The child's practice offers (spec §5.5 Offers, D-206), in a fixed number
 * of plain queries whatever the number of observations or runs:
 *
 * 1. per active class subject of the current enrolment: its curriculum, the
 *    current version V and V's catalogue;
 * 2. the child's own observations (every institute, like mastery) of those
 *    misconceptions inside the window, folded by MisconceptionTracker; only
 *    `recurring` ones are offered;
 * 3. practice material per (V, misconception); none → no offer;
 * 4. the child's practice runs started today and the open ones: an open,
 *    usable practice run for the misconception keeps its offer (even when it
 *    stopped being `recurring` or its material is no longer placed, because
 *    P1 resumes it first, C42); `practised_today` and `daily_limit` make an
 *    offer unavailable;
 * 5. ordered by the latest hit date (newest first), catalogue position, id.
 *
 * The staff title and tips never appear: a child sees the learner title only
 * (D-228).
 */
final class PracticeOffers
{
    /** @var array<string, VersionConcepts> */
    private array $versions = [];

    public function __construct(
        private readonly LearnerScope $scope,
        private readonly ConceptMaterial $material,
        private readonly OpenRuns $openRuns,
    ) {}

    /**
     * Every offer of the child's current class subjects (or of the given
     * ones), in offer order.
     *
     * @param  iterable<ClassSubject>  $classSubjects
     * @return list<array{class_subject_id: string, subject: array<string, mixed>, misconception: array<string, mixed>, concept: array<string, mixed>|null, estimated_minutes: int, open_run_id: string|null, available: bool, reason: string|null}>
     */
    public function forStudent(string $studentId, StudentEnrollment $current, iterable $classSubjects, CarbonInterface $now, string $locale): array
    {
        $built = $this->build($studentId, $current, $classSubjects, $now, $locale);
        $offers = $built['offers'];
        usort($offers, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_column($offers, 'offer');
    }

    /**
     * The subject page's `mistakes` (L2, §8.3 MistakeProgress): the class
     * subject's catalogued misconceptions that are `recurring` or `fading`
     * for the child (never `seen`), in catalogue order of the current
     * version, each with its offer or null.
     *
     * @return list<array{misconception: array<string, mixed>, state: string, offer: array<string, mixed>|null}>
     */
    public function mistakes(string $studentId, StudentEnrollment $current, ClassSubject $classSubject, CarbonInterface $now, string $locale): array
    {
        $built = $this->build($studentId, $current, [$classSubject], $now, $locale);

        if ($built['subjects'] === []) {
            return [];
        }

        $concepts = $built['subjects'][0]['concepts'];
        $offers = [];

        foreach ($built['offers'] as $entry) {
            $offers[$entry['offer']['misconception']['learning_misconception_id']] = $entry['offer'];
        }

        $mistakes = [];

        foreach ($concepts->misconceptionIds() as $misconceptionId) {
            $state = $built['states'][$misconceptionId]['state'] ?? null;

            if ($state !== 'recurring' && $state !== 'fading') {
                continue;
            }

            $mistakes[] = [
                'misconception' => $concepts->learnerMisconception($misconceptionId, $locale),
                'state' => $state,
                'offer' => $offers[$misconceptionId] ?? null,
            ];
        }

        return $mistakes;
    }

    /**
     * @param  iterable<ClassSubject>  $classSubjects
     * @return array{subjects: list<array{class_subject: ClassSubject, concepts: VersionConcepts}>, states: array<string, array<string, mixed>>, offers: list<array{sort: list<mixed>, offer: array<string, mixed>}>}
     */
    private function build(string $studentId, StudentEnrollment $current, iterable $classSubjects, CarbonInterface $now, string $locale): array
    {
        $today = LearnerClock::dateOf($now, (string) config('vth.learning.timezone'));
        $subjects = [];

        foreach ($classSubjects as $classSubject) {
            $curriculum = $this->scope->curriculum($classSubject);
            $version = $this->scope->currentVersion($curriculum);

            if ($curriculum === null || $version === null) {
                continue;
            }

            $concepts = $this->versions[$version->id] ??= VersionConcepts::load($version->id);

            if ($concepts->misconceptionIds() !== []) {
                $subjects[] = ['class_subject' => $classSubject, 'concepts' => $concepts];
            }
        }

        if ($subjects === []) {
            return ['subjects' => [], 'states' => [], 'offers' => []];
        }

        $misconceptionIds = array_values(array_unique(array_merge(...array_map(fn (array $entry): array => $entry['concepts']->misconceptionIds(), $subjects))));
        $states = self::states($studentId, $misconceptionIds, $today);
        $runs = $this->runs($studentId, $current, $now, $today);
        $perMisconception = (int) config('vth.practice.per_misconception_per_day');
        $limited = count($runs['today']) >= (int) config('vth.practice.per_day');
        $offers = [];

        foreach ($subjects as ['class_subject' => $classSubject, 'concepts' => $concepts]) {
            $subject = AcademicPresenter::subject($classSubject->subject);

            foreach ($concepts->misconceptionIds() as $misconceptionId) {
                $open = $runs['open'][$classSubject->id.'|'.$misconceptionId] ?? null;
                $state = $states[$misconceptionId] ?? null;
                $material = $open === null && ($state['state'] ?? null) === 'recurring'
                    ? $this->material->practice($concepts->curriculumId, $concepts->versionId, $misconceptionId)
                    : null;

                if ($open === null && $material === null) {
                    continue;
                }

                $practisedToday = count(array_filter($runs['today'], fn (LearningRun $run): bool => $run->focus_misconception_id === $misconceptionId)) >= $perMisconception;
                $reason = match (true) {
                    $open !== null => null,
                    $practisedToday => 'practised_today',
                    $limited => 'daily_limit',
                    default => null,
                };
                $minutes = $open !== null ? ($runs['minutes'][$open->content_version_id] ?? null) : $material['estimated_minutes'];

                $offers[] = [
                    'sort' => [self::invert($state['last_hit_on'] ?? ''), $concepts->misconceptionPosition($misconceptionId), $misconceptionId],
                    'offer' => [
                        'class_subject_id' => $classSubject->id,
                        'subject' => $subject,
                        'misconception' => $concepts->learnerMisconception($misconceptionId, $locale),
                        'concept' => $concepts->ref((string) $concepts->misconceptionConcept($misconceptionId), $locale),
                        'estimated_minutes' => $minutes ?? (int) config('vth.learning.review_default_minutes'),
                        'open_run_id' => $open?->id,
                        'available' => $open !== null || $reason === null,
                        'reason' => $reason,
                    ],
                ];
            }
        }

        return ['subjects' => $subjects, 'states' => $states, 'offers' => $offers];
    }

    /**
     * The offers of the learn home (L1): the first `offers_shown`, available
     * ones first, each group in offer order.
     *
     * @param  list<array<string, mixed>>  $offers
     * @return list<array<string, mixed>>
     */
    public static function shown(array $offers): array
    {
        $available = array_values(array_filter($offers, fn (array $offer): bool => $offer['available']));
        $other = array_values(array_filter($offers, fn (array $offer): bool => ! $offer['available']));

        return array_slice([...$available, ...$other], 0, (int) config('vth.practice.offers_shown'));
    }

    /**
     * The child's misconception states on a date (MisconceptionTracker over
     * the child's own observations at every institute, one query).
     *
     * @param  list<string>  $misconceptionIds
     * @return array<string, array{state: string, hits: int, hit_dates: int, hit_lineages: int, first_hit_on: string, last_hit_on: string, clean_after: int}>
     */
    public static function states(string $studentId, array $misconceptionIds, string $today): array
    {
        if ($misconceptionIds === []) {
            return [];
        }

        $window = (int) config('vth.misconceptions.window_days');
        $from = self::shift($today, -($window - 1));
        $rows = DB::table('learning_misconception_observations')
            ->where('student_user_id', $studentId)
            ->whereIn('learning_misconception_id', $misconceptionIds)
            ->where('local_date', '>=', $from)
            ->where('local_date', '<=', $today)
            ->get(['id', 'learning_misconception_id', 'outcome', 'local_date', 'question_lineage_id', 'occurred_at'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
                'outcome' => (string) $row->outcome,
                'local_date' => substr((string) $row->local_date, 0, 10),
                'lineage' => (string) $row->question_lineage_id,
                'at' => (string) $row->occurred_at,
            ])
            ->all();

        return MisconceptionTracker::statesByMisconception(
            $rows,
            $today,
            $window,
            (int) config('vth.misconceptions.recurring_min_dates'),
            (int) config('vth.misconceptions.recurring_min_lineages'),
            (int) config('vth.misconceptions.fading_min_clean'),
            (int) config('vth.misconceptions.fading_min_clean_dates'),
        );
    }

    /**
     * The child's practice runs of today and the open usable ones, keyed by
     * `class_subject_id|misconception`, with the minutes of their versions.
     *
     * @return array{today: list<LearningRun>, open: array<string, LearningRun>, minutes: array<string, int|null>}
     */
    private function runs(string $studentId, StudentEnrollment $current, CarbonInterface $now, string $today): array
    {
        $runs = LearningRun::query()
            ->where('student_user_id', $studentId)
            ->where('kind', 'practice')
            ->where(fn ($query) => $query->where('started_on', $today)->orWhereIn('status', ['explaining', 'checking']))
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get();
        $open = $runs->filter(fn (LearningRun $run): bool => in_array($run->status->value, ['explaining', 'checking'], true)
            && $run->session_class_id === $current->session_class_id);
        $reasons = $this->openRuns->reasons($open, $current, $now);
        $usable = [];

        foreach ($open as $run) {
            if ($reasons[$run->id] === null) {
                $usable[$run->class_subject_id.'|'.$run->focus_misconception_id] ??= $run;
            }
        }

        $minutes = $usable === [] ? [] : DB::table('content_versions')
            ->whereIn('id', array_values(array_unique(array_map(fn (LearningRun $run): string => $run->content_version_id, $usable))))
            ->pluck('estimated_minutes', 'id')
            ->map(fn (mixed $value): ?int => $value === null ? null : (int) $value)
            ->all();

        return [
            // Every practice run started today, open or not (the per-day rules).
            'today' => array_values($runs->filter(fn (LearningRun $run): bool => substr((string) $run->started_on, 0, 10) === $today)->all()),
            'open' => $usable,
            'minutes' => $minutes,
        ];
    }

    /**
     * A sort key that orders later dates first (an empty date last).
     */
    private static function invert(string $date): string
    {
        return $date === '' ? '~' : strtr($date, '0123456789', '9876543210');
    }

    /**
     * A `Y-m-d` date moved by whole days, on the calendar only.
     */
    public static function shift(string $date, int $days): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return gmdate('Y-m-d', (int) gmmktime(0, 0, 0, $month, $day + $days, $year));
    }
}

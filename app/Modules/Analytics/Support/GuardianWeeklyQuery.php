<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\MasteryMachine;
use App\Modules\Learning\Support\MisconceptionTracker;
use App\Modules\Learning\Support\VersionConcepts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The guardian weekly summary (G1, spec §5.7, D-219, D-235), computed on
 * read from rows recorded at the link's institute only, in a fixed number
 * of plain queries:
 *
 * - the weeks: SchoolWeek (Saturday–Friday, this week to today and the three
 *   before); the chosen week ends at `end′` = min(end, today);
 * - `days`: seven dates with `studied` (the §5.7 activity: a learning run
 *   started or a learning answer given that date; class-check answers and
 *   paper marks never count), `rest` (a rest weekday) and `future`;
 * - `lessons_finished`, `practice_done` (runs ended in the week) and
 *   `assessments_done` (in-app attempts handed in during the week, plus
 *   entered paper sheets of checks that opened in the week);
 * - `subjects` (only while the child's current enrolment is at the link's
 *   institute): per active class subject with a current version, the
 *   concept states folded from the evidence up to `end′` and the
 *   misconception states as of `end′`, named from the current catalogue by
 *   the learner title and the home tip only (D-228);
 * - `paused` and `staff_insights` from the link institute's features.
 *
 * No score, percentage, rank, chart, time of day or other child.
 */
final class GuardianWeeklyQuery
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * The selectable weeks, newest first.
     *
     * @return list<array{start: string, end: string}>
     */
    public static function weeks(string $today): array
    {
        return SchoolWeek::weeks($today, (int) config('vth.analytics.week_start_iso'), (int) config('vth.analytics.guardian_weeks'));
    }

    /**
     * @param  string|null  $weekStart  one of the selectable starts, or null for this week
     * @return array<string, mixed>
     */
    public function forChild(string $instituteId, string $studentId, ?string $weekStart, string $locale): array
    {
        $today = LearnerClock::today();
        $weeks = self::weeks($today);
        $week = $weeks[0];

        foreach ($weeks as $candidate) {
            if ($candidate['start'] === $weekStart) {
                $week = $candidate;
            }
        }

        $end = min($week['end'], $today);
        $dates = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $dates[] = self::shift($week['start'], $offset);
        }

        ['enabled' => $enabled, 'never_enabled' => $neverEnabled] = $this->features->overview($instituteId);
        // Paused = off after being on; a feature never switched on at the institute (O-11) was not paused.
        $paused = fn (FeatureKey $feature): bool => ! in_array($feature, $enabled, true) && ! in_array($feature, $neverEnabled, true);
        $current = $this->scope->currentEnrollment($studentId, $instituteId);
        $studied = $this->studied($studentId, $instituteId, $week['start'], $end);
        $rest = array_map('intval', (array) config('vth.learning.streak_rest_weekdays'));
        $days = array_map(fn (string $date): array => [
            'date' => $date,
            'studied' => isset($studied[$date]),
            'rest' => ! isset($studied[$date]) && in_array((int) gmdate('N', (int) strtotime($date.' 00:00:00 UTC')), $rest, true),
            'future' => $date > $today,
        ], $dates);
        $daysStudied = count(array_filter($days, fn (array $day): bool => $day['studied']));

        return [
            'available' => $current !== null,
            'paused' => [
                'learning' => $paused(FeatureKey::Learning),
                'assessments' => $paused(FeatureKey::Assessments),
            ],
            'learning_started' => ! in_array(FeatureKey::Learning, $neverEnabled, true),
            'staff_insights' => in_array(FeatureKey::ClassInsights, $enabled, true),
            'week' => ['start' => $week['start'], 'end' => $end, 'is_current' => $week['start'] === $weeks[0]['start']],
            'weeks' => $weeks,
            'days' => $days,
            'days_studied' => $daysStudied,
            'quiet' => $daysStudied === 0,
            ...$this->counts($studentId, $instituteId, $week['start'], $end),
            'subjects' => $current === null ? [] : $this->subjects($studentId, $instituteId, $current, $end, $locale),
        ];
    }

    /**
     * The dates of the week (to `end′`) with learning activity at the
     * institute: a run started or a learning answer given.
     *
     * @return array<string, true>
     */
    private function studied(string $studentId, string $instituteId, string $from, string $to): array
    {
        return DB::table('learning_runs')
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->whereBetween('started_on', [$from, $to])
            ->distinct()
            ->pluck('started_on')
            ->merge(DB::table('learning_responses as a')
                ->join('learning_runs as r', 'r.id', '=', 'a.learning_run_id')
                ->where('a.student_user_id', $studentId)
                ->where('r.institute_id', $instituteId)
                ->whereBetween('a.answered_on', [$from, $to])
                ->distinct()
                ->pluck('a.answered_on'))
            ->mapWithKeys(fn (mixed $date): array => [substr((string) $date, 0, 10) => true])
            ->all();
    }

    /**
     * @return array{lessons_finished: int, practice_done: int, assessments_done: int}
     */
    private function counts(string $studentId, string $instituteId, string $from, string $to): array
    {
        $lessons = DB::table('learning_runs as r')
            ->join('contents as c', 'c.id', '=', 'r.content_id')
            ->where('r.student_user_id', $studentId)
            ->where('r.institute_id', $instituteId)
            ->where('r.kind', 'lesson')
            ->where('c.kind', 'lesson')
            ->where('r.status', 'completed')
            ->whereIn('r.outcome', ['passed', 'read'])
            ->whereBetween('r.ended_on', [$from, $to])
            ->distinct()
            ->count('r.content_id');
        $practice = DB::table('learning_runs')
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->where('kind', 'practice')
            ->where('status', 'completed')
            ->whereBetween('ended_on', [$from, $to])
            ->count();

        $timezone = (string) config('vth.learning.timezone');
        $start = CarbonImmutable::parse($from.' 00:00:00', $timezone)->utc();
        $stop = CarbonImmutable::parse($to.' 00:00:00', $timezone)->addDay()->utc();
        $attempts = DB::table('assessment_attempts')
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->where('status', 'submitted')
            ->where('submitted_at', '>=', LearnerClock::stamp($start))
            ->where('submitted_at', '<', LearnerClock::stamp($stop))
            ->count();
        $sheets = DB::table('assessment_paper_sheets as s')
            ->join('assessments as a', 'a.id', '=', 's.assessment_id')
            ->where('s.student_user_id', $studentId)
            ->where('s.institute_id', $instituteId)
            ->where('s.status', 'entered')
            ->whereBetween('a.opens_on', [$from, $to])
            ->count();

        return ['lessons_finished' => $lessons, 'practice_done' => $practice, 'assessments_done' => $attempts + $sheets];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function subjects(string $studentId, string $instituteId, StudentEnrollment $current, string $end, string $locale): array
    {
        $namesShown = (int) config('vth.analytics.guardian_names_shown');
        $mistakesShown = (int) config('vth.analytics.guardian_mistakes_shown');
        $fold = MasteryMachine::fold(
            DB::table('learning_concept_evidence as e')
                ->join('learning_runs as r', 'r.id', '=', 'e.learning_run_id')
                ->where('e.student_user_id', $studentId)
                ->where('r.institute_id', $instituteId)
                ->where('e.local_date', '<=', $end)
                ->orderBy('e.occurred_at')
                ->orderBy('e.id')
                ->get(['e.id', 'e.learning_concept_id', 'e.passed', 'e.local_date', 'e.occurred_at']),
            (int) config('vth.learning.struggle_after_failed_rounds'),
            (int) config('vth.learning.review_delay_days'),
        );
        $window = (int) config('vth.misconceptions.window_days');
        $states = MisconceptionTracker::statesByMisconception(
            DB::table('learning_misconception_observations')
                ->where('student_user_id', $studentId)
                ->where('institute_id', $instituteId)
                ->where('local_date', '>=', self::shift($end, -($window - 1)))
                ->where('local_date', '<=', $end)
                ->get(['id', 'learning_misconception_id', 'outcome', 'local_date', 'question_lineage_id', 'occurred_at'])
                ->map(fn (object $row): array => [
                    'id' => (string) $row->id,
                    'learning_misconception_id' => (string) $row->learning_misconception_id,
                    'outcome' => (string) $row->outcome,
                    'local_date' => substr((string) $row->local_date, 0, 10),
                    'lineage' => (string) $row->question_lineage_id,
                    'at' => (string) $row->occurred_at,
                ])
                ->all(),
            $end,
            $window,
            (int) config('vth.misconceptions.recurring_min_dates'),
            (int) config('vth.misconceptions.recurring_min_lineages'),
            (int) config('vth.misconceptions.fading_min_clean'),
            (int) config('vth.misconceptions.fading_min_clean_dates'),
        );
        $subjects = [];

        foreach ($this->scope->classSubjects($current) as $classSubject) {
            $version = $this->scope->currentVersion($this->scope->curriculum($classSubject));

            if ($version === null) {
                continue;
            }

            $concepts = VersionConcepts::load($version->id);
            $doingWell = [];
            $needsHelp = [];

            foreach ($concepts->ids() as $id) {
                $state = $fold[$id]['state'] ?? null;

                if (in_array($state, ['mastered', 'provisional'], true) && count($doingWell) < $namesShown) {
                    $doingWell[] = $concepts->name($id, $locale);
                }

                if ($state === 'struggling' && count($needsHelp) < $namesShown) {
                    $needsHelp[] = $concepts->name($id, $locale);
                }
            }

            $recurring = [];
            $fading = [];

            foreach ($concepts->misconceptionIds() as $id) {
                $state = $states[$id] ?? null;
                $sort = [strtr((string) ($state['last_hit_on'] ?? ''), '0123456789', '9876543210'), $concepts->misconceptionPosition($id), $id];

                if (($state['state'] ?? null) === 'recurring') {
                    $recurring[] = ['sort' => $sort, 'id' => $id];
                } elseif (($state['state'] ?? null) === 'fading') {
                    $fading[] = ['sort' => $sort, 'id' => $id];
                }
            }

            usort($recurring, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
            usort($fading, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

            $subjects[] = [
                'subject' => AcademicPresenter::subject($classSubject->subject),
                'doing_well' => $doingWell,
                'needs_help' => $needsHelp,
                'returning_mistakes' => array_map(
                    fn (array $entry): array => $concepts->guardianMisconception($entry['id'], $locale),
                    array_slice($recurring, 0, $mistakesShown),
                ),
                'improving' => array_map(function (array $entry) use ($concepts, $locale): array {
                    $mistake = $concepts->guardianMisconception($entry['id'], $locale);

                    return ['learner_title' => $mistake['learner_title'], 'lang' => $mistake['lang']];
                }, array_slice($fading, 0, 2)),
            ];
        }

        return $subjects;
    }

    /**
     * A `Y-m-d` date moved by whole days, on the calendar only.
     */
    private static function shift(string $date, int $days): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return gmdate('Y-m-d', (int) gmmktime(0, 0, 0, $month, $day + $days, $year));
    }
}

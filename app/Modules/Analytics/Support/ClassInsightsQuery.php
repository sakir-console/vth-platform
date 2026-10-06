<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\MasteryMachine;
use App\Modules\Learning\Support\MisconceptionTracker;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The teacher's class insights of one assignment (T1, spec §5.7 Class
 * insights; D-212…D-216, D-218, D-235), computed on read in a fixed number
 * of plain, lock-free queries whatever the size of the class:
 *
 * 1. the roster now (TeachingScope), the class subject's current curriculum
 *    version V with its concepts and catalogue, and `since` (InsightsSince);
 * 2. the evidence of roster children's runs with this institute and class
 *    subject, dated on or after `since`, folded per child (MasteryMachine);
 * 3. their observations with this institute and class subject in the
 *    misconception window (from `since` at the earliest), folded per child
 *    and misconception (MisconceptionTracker);
 * 4. "in class tests": the answers and entered paper marks of roster
 *    children in this section's published or closed checks that opened in
 *    the window, joined to the wrong-answer links (voided items left out;
 *    the teacher's own checks are not limited by `since`);
 * 5. stuck spots: learner confusions per content of V (RUN_KINDS), shown
 *    only when at least `stuck_spot_min_students` children tapped (D-215);
 * 6. activity (§5.7): distinct dates with a learning run started or a
 *    learning answer given in this class subject; assessment answers and
 *    marks never count;
 * 7. the practice material of V's catalogue and the `learning` state.
 *
 * Every list of children is in roll order and names a child by the
 * enrolment id only (D-213). The global mastery projection is never read
 * (D-216). The static readers are shared with the child insight (T2) and the
 * institute overview (O1).
 */
final class ClassInsightsQuery
{
    private const STATES = ['not_started', 'learning', 'provisional', 'mastered', 'struggling'];

    public function __construct(
        private readonly TeachingScope $scope,
        private readonly ConceptMaterial $material,
        private readonly InstituteFeatures $features,
        private readonly LessonPlacement $placement,
    ) {}

    /**
     * @param  Collection<int, StudentEnrollment>  $roster  roll order
     * @return array<string, mixed>
     */
    public function forAssignment(InstructorAssignment $assignment, Collection $roster, string $locale): array
    {
        $today = LearnerClock::today();
        $since = InsightsSince::of($assignment->institute_id);
        ['curriculum' => $curriculum, 'version' => $version, 'concepts' => $concepts] = $this->scope->curriculum($assignment);
        $classSubjectId = $assignment->class_subject_id;
        $studentIds = self::studentIds($roster);
        $windowDays = (int) config('vth.misconceptions.window_days');
        $activityDays = (int) config('vth.analytics.activity_days');
        $stuckDays = (int) config('vth.analytics.stuck_spot_days');

        $folds = array_map(fn (array $rows): array => self::fold($rows), self::evidence($assignment->institute_id, [$classSubjectId], $studentIds, $since)[$classSubjectId] ?? []);
        $states = array_map(
            fn (array $rows): array => self::track($rows, $today),
            self::observations($assignment->institute_id, [$classSubjectId], $studentIds, InsightsSince::later(InsightsSince::shift($today, -($windowDays - 1)), $since), $today)[$classSubjectId] ?? [],
        );
        $tests = self::testHits($assignment->class_section_id, $classSubjectId, $studentIds, InsightsSince::shift($today, -($windowDays - 1)), $today);
        $activity = self::activity($assignment->institute_id, [$classSubjectId], $studentIds, InsightsSince::later(InsightsSince::shift($today, -($activityDays - 1)), $since), $today)[$classSubjectId] ?? [];
        $stuck = $version === null || $curriculum === null
            ? []
            : $this->stuckSpots($assignment->institute_id, $classSubjectId, $curriculum->id, $version->id, $studentIds, InsightsSince::later(InsightsSince::shift($today, -($stuckDays - 1)), $since), $locale);
        $practice = $concepts === null || $curriculum === null ? [] : $this->material->hasPractice($curriculum->id, $concepts->versionId, $concepts->misconceptionIds());

        $misconceptions = $concepts === null ? [] : self::misconceptions($roster, $concepts, $states, $tests, $practice, $locale);

        return [
            'today' => $today,
            'data_since' => $since,
            'learning_paused' => ! $this->features->isEnabled($assignment->institute_id, FeatureKey::Learning),
            'curriculum_available' => $concepts !== null,
            'windows' => ['activity_days' => $activityDays, 'misconception_days' => $windowDays, 'stuck_spot_days' => $stuckDays],
            'stuck_spot_min_students' => (int) config('vth.analytics.stuck_spot_min_students'),
            'students' => self::students($roster, $concepts, $folds, $states, $activity, $locale),
            'concepts' => $concepts === null ? [] : self::concepts($roster, $concepts, $folds, $locale),
            'misconceptions' => $misconceptions,
            'stuck_spots' => $stuck,
        ];
    }

    /**
     * @param  Collection<int, StudentEnrollment>  $roster
     * @return list<string>
     */
    public static function studentIds(Collection $roster): array
    {
        return $roster->pluck('student_user_id')->map(fn (mixed $id): string => (string) $id)->values()->all();
    }

    /**
     * Evidence of the given children's runs with the institute and the class
     * subjects, dated on or after `since`, by class subject and child, each
     * in (occurred_at, id) order (one query).
     *
     * @param  list<string>  $classSubjectIds
     * @param  list<string>  $studentIds
     * @return array<string, array<string, list<object>>>
     */
    public static function evidence(string $instituteId, array $classSubjectIds, array $studentIds, string $since, ?string $until = null): array
    {
        $grouped = [];

        if ($classSubjectIds === [] || $studentIds === []) {
            return $grouped;
        }

        $rows = DB::table('learning_concept_evidence as e')
            ->join('learning_runs as r', 'r.id', '=', 'e.learning_run_id')
            ->where('r.institute_id', $instituteId)
            ->whereIn('r.class_subject_id', $classSubjectIds)
            ->whereIn('e.student_user_id', $studentIds)
            ->where('e.local_date', '>=', $since)
            ->when($until !== null, fn ($query) => $query->where('e.local_date', '<=', $until))
            ->orderBy('e.occurred_at')
            ->orderBy('e.id')
            ->get(['e.id', 'e.student_user_id', 'e.learning_concept_id', 'e.passed', 'e.local_date', 'e.occurred_at', 'r.class_subject_id']);

        foreach ($rows as $row) {
            $grouped[(string) $row->class_subject_id][(string) $row->student_user_id][] = $row;
        }

        return $grouped;
    }

    /**
     * @param  list<object>  $rows
     * @return array<string, array<string, mixed>>
     */
    public static function fold(array $rows): array
    {
        return MasteryMachine::fold($rows, (int) config('vth.learning.struggle_after_failed_rounds'), (int) config('vth.learning.review_delay_days'));
    }

    /**
     * Observations of the given children with the institute and the class
     * subjects from a date to today, by class subject and child, as
     * MisconceptionTracker rows (one query).
     *
     * @param  list<string>  $classSubjectIds
     * @param  list<string>  $studentIds
     * @return array<string, array<string, list<array<string, string>>>>
     */
    public static function observations(string $instituteId, array $classSubjectIds, array $studentIds, string $from, string $today): array
    {
        $grouped = [];

        if ($classSubjectIds === [] || $studentIds === []) {
            return $grouped;
        }

        foreach (DB::table('learning_misconception_observations')
            ->where('institute_id', $instituteId)
            ->whereIn('class_subject_id', $classSubjectIds)
            ->whereIn('student_user_id', $studentIds)
            ->whereBetween('local_date', [$from, $today])
            ->get(['id', 'class_subject_id', 'student_user_id', 'learning_misconception_id', 'outcome', 'local_date', 'question_lineage_id', 'occurred_at']) as $row) {
            $grouped[(string) $row->class_subject_id][(string) $row->student_user_id][] = [
                'id' => (string) $row->id,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
                'outcome' => (string) $row->outcome,
                'local_date' => substr((string) $row->local_date, 0, 10),
                'lineage' => (string) $row->question_lineage_id,
                'at' => (string) $row->occurred_at,
            ];
        }

        return $grouped;
    }

    /**
     * The misconception states of one child's rows as of a day.
     *
     * @param  list<array<string, string>>  $rows
     * @return array<string, array<string, mixed>>
     */
    public static function track(array $rows, string $today): array
    {
        return MisconceptionTracker::statesByMisconception(
            $rows,
            $today,
            (int) config('vth.misconceptions.window_days'),
            (int) config('vth.misconceptions.recurring_min_dates'),
            (int) config('vth.misconceptions.recurring_min_lineages'),
            (int) config('vth.misconceptions.fading_min_clean'),
            (int) config('vth.misconceptions.fading_min_clean_dates'),
        );
    }

    /**
     * The dates on which the given children were active (§5.7 Activity: a
     * learning run started, or a learning answer given, in the class
     * subject at the institute), by class subject and child (two queries).
     * Assessment answers, attempts, paper sheets and marks never count.
     *
     * @param  list<string>  $classSubjectIds
     * @param  list<string>  $studentIds
     * @return array<string, array<string, array<string, true>>>
     */
    public static function activity(string $instituteId, array $classSubjectIds, array $studentIds, string $from, string $today): array
    {
        $active = [];

        if ($classSubjectIds === [] || $studentIds === []) {
            return $active;
        }

        $runs = DB::table('learning_runs')
            ->where('institute_id', $instituteId)
            ->whereIn('class_subject_id', $classSubjectIds)
            ->whereIn('student_user_id', $studentIds)
            ->whereBetween('started_on', [$from, $today])
            ->distinct()
            ->get(['class_subject_id', 'student_user_id', 'started_on as day']);
        $answers = DB::table('learning_responses as a')
            ->join('learning_runs as r', 'r.id', '=', 'a.learning_run_id')
            ->where('r.institute_id', $instituteId)
            ->whereIn('r.class_subject_id', $classSubjectIds)
            ->whereIn('a.student_user_id', $studentIds)
            ->whereBetween('a.answered_on', [$from, $today])
            ->distinct()
            ->get(['r.class_subject_id', 'a.student_user_id', 'a.answered_on as day']);

        foreach ($runs->concat($answers) as $row) {
            $active[(string) $row->class_subject_id][(string) $row->student_user_id][substr((string) $row->day, 0, 10)] = true;
        }

        return $active;
    }

    /**
     * The misconceptions roster children showed in this section's tests:
     * answers and entered paper marks of published or closed checks of the
     * section and class subject that opened between the dates, joined to the
     * wrong-answer links on the chosen option or the written number; voided
     * items are left out (three queries).
     *
     * @param  list<string>  $studentIds
     * @return array<string, array<string, array<string, string>>> child => misconception => assessment id => date
     */
    public static function testHits(string $sectionId, string $classSubjectId, array $studentIds, string $from, string $today): array
    {
        $assessments = DB::table('assessments')
            ->where('class_section_id', $sectionId)
            ->where('class_subject_id', $classSubjectId)
            ->whereIn('status', ['published', 'closed'])
            ->whereBetween('opens_on', [$from, $today])
            ->pluck('opens_on', 'id')
            ->map(fn (mixed $date): string => substr((string) $date, 0, 10))
            ->all();
        $hits = [];

        if ($assessments === [] || $studentIds === []) {
            return $hits;
        }

        $link = fn (string $alias) => function (JoinClause $join) use ($alias): void {
            $join->on('l.content_check_question_id', '=', $alias.'.content_check_question_id')
                ->on(function (JoinClause $answer) use ($alias): void {
                    $answer->on('l.content_check_option_id', '=', $alias.'.option_id')->orOn('l.number_value', '=', $alias.'.number_value');
                });
        };

        $answers = DB::table('assessment_answers as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.assessment_item_id')
            ->join('content_versions as v', 'v.id', '=', 'i.content_version_id')
            ->join('content_check_misconception_links as l', $link('a'))
            ->whereIn('a.assessment_id', array_keys($assessments))
            ->whereIn('a.student_user_id', $studentIds)
            ->where('a.is_correct', false)
            ->where('v.status', '<>', 'withdrawn')
            ->distinct()
            ->get(['a.student_user_id', 'l.learning_misconception_id', 'a.assessment_id', 'a.answered_on as day']);
        $marks = DB::table('assessment_paper_marks as m')
            ->join('assessment_paper_sheets as s', 's.id', '=', 'm.assessment_paper_sheet_id')
            ->join('assessment_items as i', 'i.id', '=', 'm.assessment_item_id')
            ->join('content_versions as v', 'v.id', '=', 'i.content_version_id')
            ->join('content_check_misconception_links as l', $link('m'))
            ->whereIn('m.assessment_id', array_keys($assessments))
            ->whereIn('s.student_user_id', $studentIds)
            ->where('s.status', 'entered')
            ->where('m.is_correct', false)
            ->where('v.status', '<>', 'withdrawn')
            ->distinct()
            ->get(['s.student_user_id', 'l.learning_misconception_id', 'm.assessment_id']);

        foreach ($answers as $row) {
            $hits[(string) $row->student_user_id][(string) $row->learning_misconception_id][(string) $row->assessment_id] = substr((string) $row->day, 0, 10);
        }

        foreach ($marks as $row) {
            $hits[(string) $row->student_user_id][(string) $row->learning_misconception_id][(string) $row->assessment_id] = $assessments[(string) $row->assessment_id];
        }

        return $hits;
    }

    /**
     * ConceptInsights: V's taught concepts in version order, then its
     * foundation concepts that roster children have evidence of.
     *
     * @param  Collection<int, StudentEnrollment>  $roster
     * @param  array<string, array<string, array<string, mixed>>>  $folds  child => concept => projection
     * @return list<array<string, mixed>>
     */
    private static function concepts(Collection $roster, VersionConcepts $concepts, array $folds, string $locale): array
    {
        $taught = [];
        $foundation = [];

        foreach ($concepts->ids() as $id) {
            $ref = (array) $concepts->ref($id, $locale);
            $counts = array_fill_keys(self::STATES, 0);
            $struggling = [];

            foreach ($roster as $enrollment) {
                $state = (string) ($folds[(string) $enrollment->student_user_id][$id]['state'] ?? 'not_started');
                $counts[$state]++;

                if ($state === 'struggling') {
                    $struggling[] = $enrollment;
                }
            }

            if ($ref['role'] !== 'taught' && $counts['not_started'] === $roster->count()) {
                continue;
            }

            $hint = null;

            foreach ($concepts->prerequisites($id) as $prerequisite) {
                $students = count(array_filter($struggling, fn (StudentEnrollment $enrollment): bool => ($folds[(string) $enrollment->student_user_id][$prerequisite]['state'] ?? null) === 'struggling'));

                if ($students > 0) {
                    $hint = ['concept' => $concepts->ref($prerequisite, $locale), 'students' => $students];

                    break;
                }
            }

            $entry = [
                'concept' => $ref,
                'topic' => self::topic($concepts, $id, $locale),
                'counts' => $counts,
                'struggling_ids' => array_map(fn (StudentEnrollment $enrollment): string => $enrollment->id, $struggling),
                'foundation_hint' => $hint,
            ];

            if ($ref['role'] === 'taught') {
                $taught[] = $entry;
            } else {
                $foundation[] = $entry;
            }
        }

        return [...$taught, ...$foundation];
    }

    /**
     * The TopicRef of the topic of V that introduces a concept, or null.
     *
     * @return array{lineage_id: string, title: string, lang: string}|null
     */
    public static function topic(VersionConcepts $concepts, string $conceptId, string $locale): ?array
    {
        $topic = $concepts->introducingTopic($conceptId);

        if ($topic === null) {
            return null;
        }

        $lang = $concepts->locale($locale);

        return ['lineage_id' => $topic['lineage_id'], 'title' => LocaleResolver::pick($topic['title'], $lang) ?? '', 'lang' => $lang];
    }

    /**
     * MisconceptionInsights: catalogue entries with at least one roster
     * child seen, recurring or fading, or showing it in tests; most
     * recurring first, then most in tests, then catalogue order.
     *
     * @param  Collection<int, StudentEnrollment>  $roster
     * @param  array<string, array<string, array<string, mixed>>>  $states  child => misconception => state
     * @param  array<string, array<string, array<string, string>>>  $tests  child => misconception => assessment id => date
     * @param  array<string, true>  $practice
     * @return list<array<string, mixed>>
     */
    private static function misconceptions(Collection $roster, VersionConcepts $concepts, array $states, array $tests, array $practice, string $locale): array
    {
        $entries = [];

        foreach ($concepts->misconceptionIds() as $id) {
            $recurring = [];
            $inTests = [];
            $seen = 0;
            $fading = 0;
            $last = null;

            foreach ($roster as $enrollment) {
                $studentId = (string) $enrollment->student_user_id;
                $state = $states[$studentId][$id] ?? null;

                match ($state['state'] ?? null) {
                    'recurring' => $recurring[] = $enrollment->id,
                    'seen' => $seen++,
                    'fading' => $fading++,
                    default => null,
                };

                if ($state !== null) {
                    $last = max($last ?? '', (string) $state['last_hit_on']);
                }

                if (isset($tests[$studentId][$id])) {
                    $inTests[] = $enrollment->id;
                    $last = max($last ?? '', ...array_values($tests[$studentId][$id]));
                }
            }

            if ($recurring === [] && $inTests === [] && $seen === 0 && $fading === 0) {
                continue;
            }

            $entries[] = [
                'sort' => [-count($recurring), -count($inTests), $concepts->misconceptionPosition($id), $id],
                'misconception' => $concepts->staffMisconception($id, $locale),
                'concept' => $concepts->ref((string) $concepts->misconceptionConcept($id), $locale),
                'recurring_ids' => $recurring,
                'seen_count' => $seen,
                'fading_count' => $fading,
                'in_tests_ids' => $inTests,
                'last_seen_on' => $last === '' ? null : $last,
                'practice_available' => isset($practice[$id]),
            ];
        }

        usort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(function (array $entry): array {
            unset($entry['sort']);

            return $entry;
        }, $entries);
    }

    /**
     * InsightStudentRows: every roster child in roll order.
     *
     * @param  Collection<int, StudentEnrollment>  $roster
     * @param  array<string, array<string, array<string, mixed>>>  $folds
     * @param  array<string, array<string, array<string, mixed>>>  $states
     * @param  array<string, array<string, true>>  $activity
     * @return list<array<string, mixed>>
     */
    private static function students(Collection $roster, ?VersionConcepts $concepts, array $folds, array $states, array $activity, string $locale): array
    {
        $shown = (int) config('vth.analytics.names_shown');
        $rows = [];

        foreach ($roster as $enrollment) {
            $studentId = (string) $enrollment->student_user_id;
            $struggling = [];
            $recurring = [];

            if ($concepts !== null) {
                foreach ($concepts->ids() as $id) {
                    if (($folds[$studentId][$id]['state'] ?? null) === 'struggling') {
                        $struggling[] = $concepts->name($id, $locale);
                    }
                }

                foreach ($concepts->misconceptionIds() as $id) {
                    $state = $states[$studentId][$id] ?? null;

                    if (($state['state'] ?? null) === 'recurring') {
                        $recurring[] = ['sort' => [strtr((string) $state['last_hit_on'], '0123456789', '9876543210'), $concepts->misconceptionPosition($id), $id], 'id' => $id];
                    }
                }

                usort($recurring, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
            }

            $rows[] = [
                'student' => TeachingScope::studentRef($enrollment),
                'active_days' => count($activity[$studentId] ?? []),
                'struggling' => array_slice($struggling, 0, $shown),
                'struggling_count' => count($struggling),
                'recurring' => array_map(function (array $entry) use ($concepts, $locale): array {
                    $misconception = (array) $concepts?->staffMisconception($entry['id'], $locale);

                    return ['learning_misconception_id' => $entry['id'], 'title' => (string) $misconception['title'], 'lang' => (string) $misconception['lang']];
                }, array_slice($recurring, 0, $shown)),
                'recurring_count' => count($recurring),
                'needs_help' => $struggling !== [] || $recurring !== [],
            ];
        }

        return $rows;
    }

    /**
     * Stuck spots (D-215): the contents of V (RUN_KINDS) where at least
     * `stuck_spot_min_students` roster children asked for another
     * explanation since a date; distinct children and taps per content, the
     * top `stuck_spots_shown` by children, taps, content id (four queries).
     *
     * @param  list<string>  $studentIds
     * @return list<array{content_id: string, kind: string, title: string, lang: string, students: int, taps: int}>
     */
    private function stuckSpots(string $instituteId, string $classSubjectId, string $curriculumId, string $versionId, array $studentIds, string $from, string $locale): array
    {
        $min = (int) config('vth.analytics.stuck_spot_min_students');
        $placed = [];

        foreach ($this->placement->topicPlacements($curriculumId, $versionId, null, LessonPlacement::RUN_KINDS) as $row) {
            $placed[(string) $row->content_id] ??= (string) $row->content_version_id;
        }

        foreach ($this->placement->conceptPlacements($curriculumId, $versionId, null, LessonPlacement::RUN_KINDS) as $row) {
            $placed[(string) $row->content_id] ??= (string) $row->content_version_id;
        }

        $spots = $studentIds === [] ? collect() : DB::table('learning_confusions as c')
            ->join('learning_runs as r', 'r.id', '=', 'c.learning_run_id')
            ->where('r.institute_id', $instituteId)
            ->where('r.class_subject_id', $classSubjectId)
            ->whereIn('c.student_user_id', $studentIds)
            ->where('c.trigger_kind', 'learner')
            ->where('c.occurred_at', '>=', InsightsSince::startOf($from))
            ->groupBy('r.content_id')
            ->havingRaw('count(distinct c.student_user_id) >= ?', [$min])
            ->selectRaw('r.content_id, count(distinct c.student_user_id) as students, count(*) as taps')
            ->get();

        $spots = $spots
            ->filter(fn (object $row): bool => isset($placed[(string) $row->content_id]))
            ->map(fn (object $row): array => ['content_id' => (string) $row->content_id, 'students' => (int) $row->students, 'taps' => (int) $row->taps])
            ->sort(fn (array $a, array $b): int => [-$a['students'], -$a['taps'], $a['content_id']] <=> [-$b['students'], -$b['taps'], $b['content_id']])
            ->take((int) config('vth.analytics.stuck_spots_shown'))
            ->values();

        $contentIds = $spots->pluck('content_id')->all();
        $versionIds = array_values(array_map(fn (string $contentId): string => $placed[$contentId], $contentIds));
        $kinds = $contentIds === [] ? [] : DB::table('contents')->whereIn('id', $contentIds)->pluck('kind', 'id')->all();
        $titles = [];

        if ($versionIds !== []) {
            foreach (DB::table('content_version_translations')->whereIn('content_version_id', $versionIds)->get(['content_version_id', 'locale', 'title']) as $row) {
                $titles[(string) $row->content_version_id][(string) $row->locale] = $row->title;
            }
        }

        return $spots->map(function (array $spot) use ($placed, $kinds, $titles, $locale): array {
            $title = $titles[$placed[$spot['content_id']]] ?? [];
            $lang = $locale === 'en' && ($title['en'] ?? null) !== null ? 'en' : 'bn';

            return [
                'content_id' => $spot['content_id'],
                'kind' => (string) ($kinds[$spot['content_id']] ?? 'lesson'),
                'title' => (string) ($title[$lang] ?? ''),
                'lang' => $lang,
                'students' => $spot['students'],
                'taps' => $spot['taps'],
            ];
        })->all();
    }
}

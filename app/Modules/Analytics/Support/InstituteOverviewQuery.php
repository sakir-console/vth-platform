<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Support\Facades\DB;

/**
 * The Institute Admin's learning overview (O1, spec §5.7 Institute
 * overview; D-212, D-214, D-216, D-218, D-235): per active class of the
 * active session (sections merged), per active class subject, counts of
 * children only, never a child id or name.
 *
 * - `enrolled` (active enrolments) is the group of every count; a class
 *   under `min_group_size` shows its enrolment only (`suppressed`);
 * - `active_7d` and `finished_lesson_7d` are CountBands (SmallCount: 1–4
 *   children, or a complement of 1–4, are hidden) over the last
 *   `admin_active_days`, from `since` at the earliest; activity is the §5.7
 *   definition (learning runs started and learning answers; assessment
 *   answers and marks never count);
 * - `struggling_concepts` and `recurring_misconceptions` fold the class
 *   subject's evidence and observations since `since`, and list an entry
 *   only when SmallCount::listable (at least `min` children on it and at
 *   least `min` not on it), at most `overview_items_shown`, most children
 *   first, then version or catalogue order;
 * - `assessments`: counts of published and closed checks (not children).
 *
 * The queries are grouped over every class subject, so their number does
 * not grow with the number of children; the global mastery projection is
 * never read.
 */
final class InstituteOverviewQuery
{
    public function __construct(
        private readonly InstituteScope $scope,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forInstitute(string $instituteId, string $locale): array
    {
        $today = LearnerClock::today();
        $since = InsightsSince::of($instituteId);
        $min = (int) config('vth.analytics.min_group_size');
        $session = $this->scope->session($instituteId);
        $head = [
            'session' => $session === null ? null : ['id' => $session->id, 'name' => $session->name],
            'today' => $today,
            'data_since' => $since,
            'min_group_size' => $min,
            'learning_paused' => ! $this->features->isEnabled($instituteId, FeatureKey::Learning),
        ];

        if ($session === null) {
            return [...$head, 'classes' => []];
        }

        $classes = $this->scope->classes($session);
        $enrolled = $this->scope->enrolled($session->id);
        $listed = $classes->filter(fn (SessionClass $class): bool => count($enrolled[$class->id] ?? []) >= $min);
        $classSubjects = $this->scope->classSubjects($session)->filter(fn (ClassSubject $classSubject): bool => $listed->contains('id', $classSubject->session_class_id))->values();
        $classSubjectIds = $classSubjects->pluck('id')->all();
        $studentIds = array_values(array_unique(array_merge([], ...array_values(array_map(fn (SessionClass $class): array => $enrolled[$class->id] ?? [], $listed->all())))));
        $versions = $this->scope->currentVersions($classSubjects);
        $concepts = [];

        foreach ($versions as $version) {
            if ($version !== null) {
                $concepts[$version->id] ??= VersionConcepts::load($version->id);
            }
        }

        $activeFrom = InsightsSince::later(InsightsSince::shift($today, -((int) config('vth.analytics.admin_active_days') - 1)), $since);
        $windowFrom = InsightsSince::later(InsightsSince::shift($today, -((int) config('vth.misconceptions.window_days') - 1)), $since);
        $active = ClassInsightsQuery::activity($instituteId, $classSubjectIds, $studentIds, $activeFrom, $today);
        $finished = $this->finished($instituteId, $classSubjectIds, $studentIds, $activeFrom, $today);
        $evidence = ClassInsightsQuery::evidence($instituteId, $classSubjectIds, $studentIds, $since);
        $observations = ClassInsightsQuery::observations($instituteId, $classSubjectIds, $studentIds, $windowFrom, $today);
        $assessments = $this->assessments($instituteId, $session->id, $classSubjectIds);

        return [...$head, 'classes' => $classes->map(function (SessionClass $class) use ($enrolled, $min, $classSubjects, $versions, $concepts, $active, $finished, $evidence, $observations, $assessments, $today, $locale): array {
            $students = $enrolled[$class->id] ?? [];
            $group = count($students);
            $suppressed = $group < $min;

            return [
                'session_class_id' => $class->id,
                'level' => AcademicPresenter::level($class->level),
                'enrolled' => $group,
                'suppressed' => $suppressed,
                'subjects' => $suppressed ? [] : $classSubjects
                    ->filter(fn (ClassSubject $classSubject): bool => $classSubject->session_class_id === $class->id)
                    ->values()
                    ->map(function (ClassSubject $classSubject) use ($students, $group, $min, $versions, $concepts, $active, $finished, $evidence, $observations, $assessments, $today, $locale): array {
                        $version = $versions[$classSubject->id] ?? null;
                        $catalogue = $version === null ? null : $concepts[$version->id];
                        $count = fn (array $byStudent): int => count(array_filter($students, fn (string $id): bool => ! empty($byStudent[$id])));

                        return [
                            'class_subject_id' => $classSubject->id,
                            'subject' => AcademicPresenter::subject($classSubject->subject),
                            'active_7d' => SmallCount::band($count($active[$classSubject->id] ?? []), $group, $min),
                            'finished_lesson_7d' => SmallCount::band($count($finished[$classSubject->id] ?? []), $group, $min),
                            'struggling_concepts' => $catalogue === null ? [] : self::struggling($catalogue, $students, $evidence[$classSubject->id] ?? [], $group, $min, $locale),
                            'recurring_misconceptions' => $catalogue === null ? [] : self::recurring($catalogue, $students, $observations[$classSubject->id] ?? [], $today, $group, $min, $locale),
                            'assessments' => $assessments[$classSubject->id] ?? ['published' => 0, 'closed' => 0],
                        ];
                    })
                    ->all(),
            ];
        })->all()];
    }

    /**
     * Children who finished a lesson (a completed `passed` or `read` lesson
     * run of a lesson content) in each class subject between the dates (one
     * query).
     *
     * @param  list<string>  $classSubjectIds
     * @param  list<string>  $studentIds
     * @return array<string, array<string, true>>
     */
    private function finished(string $instituteId, array $classSubjectIds, array $studentIds, string $from, string $today): array
    {
        $finished = [];

        if ($classSubjectIds === [] || $studentIds === []) {
            return $finished;
        }

        foreach (DB::table('learning_runs as r')
            ->join('contents as c', 'c.id', '=', 'r.content_id')
            ->where('r.institute_id', $instituteId)
            ->whereIn('r.class_subject_id', $classSubjectIds)
            ->whereIn('r.student_user_id', $studentIds)
            ->where('r.kind', 'lesson')
            ->where('c.kind', 'lesson')
            ->where('r.status', 'completed')
            ->whereIn('r.outcome', ['passed', 'read'])
            ->whereBetween('r.ended_on', [$from, $today])
            ->distinct()
            ->get(['r.class_subject_id', 'r.student_user_id']) as $row) {
            $finished[(string) $row->class_subject_id][(string) $row->student_user_id] = true;
        }

        return $finished;
    }

    /**
     * Published and closed checks per class subject of the session (one
     * query).
     *
     * @param  list<string>  $classSubjectIds
     * @return array<string, array{published: int, closed: int}>
     */
    private function assessments(string $instituteId, string $sessionId, array $classSubjectIds): array
    {
        $counts = [];

        if ($classSubjectIds === []) {
            return $counts;
        }

        foreach (DB::table('assessments')
            ->where('institute_id', $instituteId)
            ->where('academic_session_id', $sessionId)
            ->whereIn('class_subject_id', $classSubjectIds)
            ->whereIn('status', ['published', 'closed'])
            ->groupBy('class_subject_id', 'status')
            ->selectRaw('class_subject_id, status, count(*) as total')
            ->get() as $row) {
            $counts[(string) $row->class_subject_id] ??= ['published' => 0, 'closed' => 0];
            $counts[(string) $row->class_subject_id][(string) $row->status] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * @param  list<string>  $students
     * @param  array<string, list<object>>  $evidence  child => rows
     * @return list<array{concept: array{name: string, lang: string}, children: int}>
     */
    private static function struggling(VersionConcepts $concepts, array $students, array $evidence, int $group, int $min, string $locale): array
    {
        $counts = [];

        foreach ($students as $studentId) {
            foreach (ClassInsightsQuery::fold($evidence[$studentId] ?? []) as $conceptId => $projection) {
                if ($projection['state'] === 'struggling' && $concepts->has((string) $conceptId)) {
                    $counts[(string) $conceptId] = ($counts[(string) $conceptId] ?? 0) + 1;
                }
            }
        }

        $entries = [];

        foreach ($counts as $conceptId => $n) {
            if (SmallCount::listable($n, $group, $min)) {
                $entries[] = ['sort' => [-$n, $concepts->position((string) $conceptId), (string) $conceptId], 'concept' => $concepts->name((string) $conceptId, $locale), 'children' => $n];
            }
        }

        return self::top($entries);
    }

    /**
     * @param  list<string>  $students
     * @param  array<string, list<array<string, string>>>  $observations  child => tracker rows
     * @return list<array{title: string, lang: string, children: int}>
     */
    private static function recurring(VersionConcepts $concepts, array $students, array $observations, string $today, int $group, int $min, string $locale): array
    {
        $counts = [];

        foreach ($students as $studentId) {
            foreach (ClassInsightsQuery::track($observations[$studentId] ?? [], $today) as $misconceptionId => $state) {
                if ($state['state'] === 'recurring' && $concepts->hasMisconception((string) $misconceptionId)) {
                    $counts[(string) $misconceptionId] = ($counts[(string) $misconceptionId] ?? 0) + 1;
                }
            }
        }

        $entries = [];

        foreach ($counts as $misconceptionId => $n) {
            if (SmallCount::listable($n, $group, $min)) {
                $staff = (array) $concepts->staffMisconception((string) $misconceptionId, $locale);
                $entries[] = ['sort' => [-$n, $concepts->misconceptionPosition((string) $misconceptionId), (string) $misconceptionId], 'title' => (string) $staff['title'], 'lang' => (string) $staff['lang'], 'children' => $n];
            }
        }

        return self::top($entries);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private static function top(array $entries): array
    {
        usort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(function (array $entry): array {
            unset($entry['sort']);

            return $entry;
        }, array_slice($entries, 0, (int) config('vth.analytics.overview_items_shown')));
    }
}

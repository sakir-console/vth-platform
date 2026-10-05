<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Assessment\Support\AssessmentResultsQuery;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerClock;
use Illuminate\Support\Facades\DB;

/**
 * The teacher's page of one child of the section (T2, spec §5.7 Child
 * insight; D-212, D-215, D-216, D-235), with the scope and `since` of the
 * class insights, in a fixed number of plain queries:
 *
 * - every concept of the current version V with its folded state and the
 *   date of its last in-scope evidence;
 * - the misconceptions of V's catalogue the child showed in the window,
 *   with state, last seen date, hit dates and practice material;
 * - per misconception, the number of this section's checks in the window
 *   in which the child showed it;
 * - 14 day squares of activity in this class subject (learning only),
 *   lessons finished and practice done in it since `since`;
 * - this section × class subject's checks that are not drafts or
 *   cancelled, newest first (at most 20), with the child's status and
 *   ResultCount.
 *
 * Never: individual answers, confusion taps, times of day, stars, badges,
 * streaks, other subjects or sessions (D-215).
 */
final class StudentInsightQuery
{
    private const ASSESSMENTS_SHOWN = 20;

    public function __construct(
        private readonly TeachingScope $scope,
        private readonly ConceptMaterial $material,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forChild(InstructorAssignment $assignment, StudentEnrollment $enrollment, string $locale): array
    {
        $today = LearnerClock::today();
        $since = InsightsSince::of($assignment->institute_id);
        ['curriculum' => $curriculum, 'version' => $version, 'concepts' => $concepts] = $this->scope->curriculum($assignment);
        $classSubjectId = $assignment->class_subject_id;
        $studentId = (string) $enrollment->student_user_id;
        $windowDays = (int) config('vth.misconceptions.window_days');
        $activityDays = (int) config('vth.analytics.activity_days');
        $windowStart = InsightsSince::shift($today, -($windowDays - 1));

        $evidence = ClassInsightsQuery::evidence($assignment->institute_id, [$classSubjectId], [$studentId], $since)[$classSubjectId][$studentId] ?? [];
        $fold = ClassInsightsQuery::fold($evidence);
        $lastEvidence = [];

        foreach ($evidence as $row) {
            $lastEvidence[(string) $row->learning_concept_id] = max($lastEvidence[(string) $row->learning_concept_id] ?? '', substr((string) $row->local_date, 0, 10));
        }

        $states = ClassInsightsQuery::track(
            ClassInsightsQuery::observations($assignment->institute_id, [$classSubjectId], [$studentId], InsightsSince::later($windowStart, $since), $today)[$classSubjectId][$studentId] ?? [],
            $today,
        );
        $tests = ClassInsightsQuery::testHits($assignment->class_section_id, $classSubjectId, [$studentId], $windowStart, $today)[$studentId] ?? [];
        $activityFrom = InsightsSince::shift($today, -($activityDays - 1));
        $active = ClassInsightsQuery::activity($assignment->institute_id, [$classSubjectId], [$studentId], InsightsSince::later($activityFrom, $since), $today)[$classSubjectId][$studentId] ?? [];
        $practice = $concepts === null || $curriculum === null ? [] : $this->material->hasPractice($curriculum->id, $concepts->versionId, $concepts->misconceptionIds());

        $conceptRows = [];
        $misconceptions = [];
        $inTests = [];

        if ($concepts !== null) {
            foreach ($concepts->ids() as $id) {
                $conceptRows[] = [
                    'concept' => $concepts->ref($id, $locale),
                    'state' => (string) ($fold[$id]['state'] ?? 'not_started'),
                    'last_evidence_on' => $lastEvidence[$id] ?? null,
                ];
            }

            foreach ($concepts->misconceptionIds() as $id) {
                $state = $states[$id] ?? null;

                if ($state !== null) {
                    $misconceptions[] = [
                        'misconception' => $concepts->staffMisconception($id, $locale),
                        'state' => (string) $state['state'],
                        'last_seen_on' => (string) $state['last_hit_on'],
                        'hit_dates' => (int) $state['hit_dates'],
                        'practice_available' => isset($practice[$id]),
                    ];
                }

                if (isset($tests[$id])) {
                    $inTests[] = ['misconception' => $concepts->staffMisconception($id, $locale), 'assessments' => count($tests[$id])];
                }
            }
        }

        $days = [];

        for ($offset = $activityDays - 1; $offset >= 0; $offset--) {
            $date = InsightsSince::shift($today, -$offset);
            $days[] = ['date' => $date, 'active' => isset($active[$date])];
        }

        return [
            'today' => $today,
            'data_since' => $since,
            'concepts' => $conceptRows,
            'misconceptions' => $misconceptions,
            'in_tests' => $inTests,
            'activity' => [
                'days' => $days,
                ...$this->finished($assignment->institute_id, $classSubjectId, $studentId, $since),
            ],
            'assessments' => $this->assessments($assignment, $studentId, $today),
        ];
    }

    /**
     * Distinct lesson contents finished (passed or read) and completed
     * practice runs in the class subject since `since` (two queries).
     *
     * @return array{lessons_finished: int, practice_done: int}
     */
    private function finished(string $instituteId, string $classSubjectId, string $studentId, string $since): array
    {
        $lessons = DB::table('learning_runs as r')
            ->join('contents as c', 'c.id', '=', 'r.content_id')
            ->where('r.student_user_id', $studentId)
            ->where('r.institute_id', $instituteId)
            ->where('r.class_subject_id', $classSubjectId)
            ->where('r.kind', 'lesson')
            ->where('c.kind', 'lesson')
            ->where('r.status', 'completed')
            ->whereIn('r.outcome', ['passed', 'read'])
            ->where('r.ended_on', '>=', $since)
            ->distinct()
            ->count('r.content_id');
        $practice = DB::table('learning_runs')
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->where('class_subject_id', $classSubjectId)
            ->where('kind', 'practice')
            ->where('status', 'completed')
            ->where('ended_on', '>=', $since)
            ->count();

        return ['lessons_finished' => $lessons, 'practice_done' => $practice];
    }

    /**
     * The section × class subject's checks that are not drafts or
     * cancelled, newest first, with the child's status and result (a fixed
     * number of queries: the checks, the statuses, the items, their versions
     * and the child's answers or marks).
     *
     * @return list<array<string, mixed>>
     */
    private function assessments(InstructorAssignment $assignment, string $studentId, string $today): array
    {
        $assessments = Assessment::query()
            ->where('institute_id', $assignment->institute_id)
            ->where('class_section_id', $assignment->class_section_id)
            ->where('class_subject_id', $assignment->class_subject_id)
            ->whereIn('status', ['published', 'closed'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::ASSESSMENTS_SHOWN)
            ->get();

        if ($assessments->isEmpty()) {
            return [];
        }

        $ids = $assessments->pluck('id')->all();
        $statuses = AssessmentResultsQuery::statuses($assessments, [$studentId], $today);
        $items = DB::table('assessment_items')->whereIn('assessment_id', $ids)->get(['id', 'assessment_id', 'content_version_id'])->groupBy('assessment_id');
        $voided = self::voided($items->flatten(1)->all());
        $answers = [];

        foreach (DB::table('assessment_answers')->whereIn('assessment_id', $ids)->where('student_user_id', $studentId)->get(['assessment_id', 'assessment_item_id', 'is_correct']) as $row) {
            $answers[(string) $row->assessment_id][(string) $row->assessment_item_id] = $row;
        }

        foreach (DB::table('assessment_paper_marks as m')
            ->join('assessment_paper_sheets as s', 's.id', '=', 'm.assessment_paper_sheet_id')
            ->whereIn('m.assessment_id', $ids)
            ->where('s.student_user_id', $studentId)
            ->get(['m.assessment_id', 'm.assessment_item_id', 'm.no_answer', 'm.is_correct']) as $row) {
            $answers[(string) $row->assessment_id][(string) $row->assessment_item_id] = $row;
        }

        return $assessments->map(function (Assessment $assessment) use ($statuses, $items, $voided, $answers, $studentId, $today): array {
            $status = $statuses[$assessment->id][$studentId];
            $scored = in_array($status, ['in_progress', 'submitted', 'ended_unsubmitted', 'entered'], true);

            return [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'delivery' => $assessment->delivery->value,
                'phase' => AssessmentPhase::of($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), $today)->value,
                'status' => $status,
                'result' => $scored ? AssessmentResultsQuery::count($items->get($assessment->id, collect())->all(), $voided, $answers[$assessment->id] ?? []) : null,
            ];
        })->all();
    }

    /**
     * Whether each item's pinned version is withdrawn (one query).
     *
     * @param  list<object>  $items
     * @return array<string, bool>
     */
    private static function voided(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $statuses = DB::table('content_versions')->whereIn('id', array_values(array_unique(array_map(fn (object $item): string => (string) $item->content_version_id, $items))))->pluck('status', 'id');
        $voided = [];

        foreach ($items as $item) {
            $voided[(string) $item->id] = (string) ($statuses[(string) $item->content_version_id] ?? 'withdrawn') === 'withdrawn';
        }

        return $voided;
    }
}

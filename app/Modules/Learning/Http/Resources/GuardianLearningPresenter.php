<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\MasteryMachine;
use App\Modules\Learning\Support\RewardQueries;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Support\Facades\DB;

/**
 * GuardianChildLearning (L15, D-157, D-196, spec §6.11): the icon-led card
 * of a verified guardian, from data recorded at the link's institute only.
 *
 * - `available`: the child's current enrolment is at that institute
 *   (otherwise `subjects: []`); `paused`: `learning` is off there. Neither
 *   changes a figure.
 * - `week`: the seven Asia/Dhaka dates ending today, active days (a run
 *   started or an answer given there) and lessons finished there.
 * - `subjects`: concept states folded (MasteryMachine::fold) from the
 *   child's evidence whose run is at the institute — never the global
 *   projection — with at most three names doing well and three needing a
 *   little help, and the number of refreshers waiting.
 * - `rewards`: stars earned there this week, and at most three badges earned
 *   there this week whose every qualifying fact was recorded there.
 *
 * No answers, scores, totals, streaks, rankings, other institutes or other
 * children.
 */
final class GuardianLearningPresenter
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly InstituteFeatures $features,
        private readonly ConceptMaterial $material,
        private readonly RewardQueries $rewards,
        private readonly BadgePresenter $badges,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forChild(string $instituteId, string $studentId, string $locale): array
    {
        $today = LearnerClock::today();
        $dates = [];

        for ($offset = (int) config('vth.learning.guardian_days') - 1; $offset >= 0; $offset--) {
            $dates[] = LearnerClock::now()->setTimezone((string) config('vth.learning.timezone'))->startOfDay()->subDays($offset)->format('Y-m-d');
        }

        $from = $dates[0];
        $current = $this->scope->currentEnrollment($studentId, $instituteId);
        $fold = $this->fold($studentId, $instituteId);

        return [
            'available' => $current !== null,
            'paused' => ! $this->features->isEnabled($instituteId, FeatureKey::Learning),
            'week' => $this->week($studentId, $instituteId, $dates),
            'subjects' => $current === null ? [] : $this->subjects($current, $fold, $today, $locale),
            'rewards' => [
                'stars_week' => $this->rewards->week($studentId, $instituteId, $from, $today),
                'badges_week' => $this->badgesWeek($studentId, $instituteId, $fold, $from, $today, $locale),
            ],
        ];
    }

    /**
     * @param  list<string>  $dates
     * @return array<string, mixed>
     */
    private function week(string $studentId, string $instituteId, array $dates): array
    {
        $from = $dates[0];
        $to = $dates[count($dates) - 1];
        $active = DB::table('learning_runs')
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
            ->map(fn (mixed $date): string => substr((string) $date, 0, 10))
            ->unique()
            ->all();

        $finished = DB::table('learning_runs as r')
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

        $days = array_map(fn (string $date): array => ['date' => $date, 'active' => in_array($date, $active, true)], $dates);

        return [
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'active_days' => count(array_filter($days, fn (array $day): bool => $day['active'])),
            'lessons_finished' => $finished,
        ];
    }

    /**
     * The child's concept states folded from the evidence recorded at the
     * institute.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fold(string $studentId, string $instituteId): array
    {
        $rows = DB::table('learning_concept_evidence as e')
            ->join('learning_runs as r', 'r.id', '=', 'e.learning_run_id')
            ->where('e.student_user_id', $studentId)
            ->where('r.institute_id', $instituteId)
            ->orderBy('e.occurred_at')
            ->orderBy('e.id')
            ->get(['e.id', 'e.learning_concept_id', 'e.passed', 'e.local_date', 'e.occurred_at']);

        return MasteryMachine::fold($rows, (int) config('vth.learning.struggle_after_failed_rounds'), (int) config('vth.learning.review_delay_days'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $fold
     * @return list<array<string, mixed>>
     */
    private function subjects(StudentEnrollment $current, array $fold, string $today, string $locale): array
    {
        $shown = (int) config('vth.learning.guardian_names_shown');
        $subjects = [];

        foreach ($this->scope->classSubjects($current) as $classSubject) {
            $curriculum = $this->scope->curriculum($classSubject);
            $version = $this->scope->currentVersion($curriculum);
            $doingWell = [];
            $needsHelp = [];
            $waiting = 0;

            if ($curriculum !== null && $version !== null) {
                $concepts = VersionConcepts::load($version->id);
                $due = [];

                foreach ($concepts->ids() as $id) {
                    $state = $fold[$id]['state'] ?? null;

                    if (in_array($state, ['mastered', 'provisional'], true) && count($doingWell) < $shown) {
                        $doingWell[] = $concepts->name($id, $locale);
                    }

                    if ($state === 'struggling' && count($needsHelp) < $shown) {
                        $needsHelp[] = $concepts->name($id, $locale);
                    }

                    $dueOn = $fold[$id]['review_due_on'] ?? null;

                    if ($dueOn !== null && $dueOn <= $today) {
                        $due[] = $id;
                    }
                }

                $waiting = count($this->material->hasReviewMaterial($curriculum->id, $version->id, $due));
            }

            $subjects[] = [
                'subject' => AcademicPresenter::subject($classSubject->subject),
                'doing_well' => $doingWell,
                'needs_help' => $needsHelp,
                'refreshers_waiting' => $waiting,
            ];
        }

        return $subjects;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fold
     * @return list<array<string, mixed>>
     */
    private function badgesWeek(string $studentId, string $instituteId, array $fold, string $from, string $to, string $locale): array
    {
        $elsewhere = DB::table('learning_runs')->where('student_user_id', $studentId)->where('institute_id', '<>', $instituteId)->exists();
        $badges = [];

        foreach ($this->rewards->badges($studentId, $instituteId) as $badge) {
            $date = substr((string) $badge->local_date, 0, 10);

            if ($date < $from || $date > $to) {
                continue;
            }

            if ($badge->badge_key === 'topic_mastered') {
                $version = VersionConcepts::load((string) $badge->curriculum_version_id);
                $topic = $version->topicByLineage((string) $badge->instance_key);

                if ($topic === null || $topic['introduces'] === []
                    || array_filter($topic['introduces'], fn (string $id): bool => ($fold[$id]['state'] ?? null) !== 'mastered') !== []) {
                    continue;
                }
            } elseif ($elsewhere) {
                continue;
            }

            $badges[] = $this->badges->view($badge, $locale);

            if (count($badges) >= (int) config('vth.learning.guardian_badges_shown')) {
                break;
            }
        }

        return $badges;
    }
}

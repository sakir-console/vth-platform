<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Content\Http\Resources\LibraryPresenter;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\LessonProgress;
use App\Modules\Learning\Support\OpenRuns;
use App\Modules\Learning\Support\PracticeOffers;
use App\Modules\Learning\Support\RewardQueries;
use App\Modules\Learning\Support\StreakCalendar;
use App\Modules\Learning\Support\SubjectOverview;
use Illuminate\Support\Facades\DB;

/**
 * LearningHome (L1, spec §9.1): the student's current class at the
 * institute with its subjects, the run to continue, the refreshers due and
 * the foundation offers across subjects, the subjects' active walks, the
 * practice offers (Phase 5: at most `vth.practice.offers_shown`, available
 * ones first) and the child's own reward summary. Without a current enrolment every list is
 * empty and `current_class` is null; the reward summary is still the
 * child's own.
 */
final class LearningHomePresenter
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly SubjectOverview $overview,
        private readonly LessonProgress $progress,
        private readonly OpenRuns $openRuns,
        private readonly LessonPlacement $placement,
        private readonly RewardQueries $rewards,
        private readonly ConceptRefPresenter $refs,
        private readonly PracticeOffers $practice,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forStudent(string $studentId, string $instituteId, string $locale): array
    {
        $now = LearnerClock::now();
        $today = LearnerClock::today();
        $current = $this->scope->currentEnrollment($studentId, $instituteId);
        $home = [
            'today' => $today,
            'current_class' => ConceptRefPresenter::learnerClass($current),
            'continue_run' => null,
            'subjects' => [],
            'refreshers_due' => [],
            'refreshers_due_total' => 0,
            'remediations' => [],
            'foundation_offers' => [],
            'practice_offers' => [],
            'rewards' => self::rewardSummary($this->rewards, $studentId, $today),
        ];

        if ($current === null) {
            return $home;
        }

        $mastery = DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->get()->keyBy('learning_concept_id')->all();
        $progress = $this->progress->forSessionClass($studentId, $current->session_class_id, $current, $now);
        $finished = $this->progress->finished($studentId, $current->session_class_id);
        $classSubjects = $this->scope->classSubjects($current);
        $due = [];
        $offers = [];

        foreach ($classSubjects as $classSubject) {
            $overview = $this->overview->build($studentId, $classSubject, $current, $mastery, $progress, $finished, $today, $locale);
            $home['subjects'][] = [
                'class_subject_id' => $classSubject->id,
                'subject' => $overview['subject'],
                'curriculum' => LibraryPresenter::rowCurriculum($overview['curriculum'], $overview['current'], $locale, $this->placement),
                // The placed contents of kind `lesson` (never a refresher): the count lessons_finished is out of, as on L3.
                'lessons_placed' => count($overview['lessons']),
                'lessons_finished' => $overview['lessons_finished'],
                'concepts' => $overview['counts'],
            ];
            array_push($due, ...$overview['due']);
            array_push($offers, ...$overview['offers']);

            if ($overview['walk'] !== null) {
                $home['remediations'][] = $overview['walk'];
            }
        }

        usort($due, fn (array $a, array $b): int => [$a['due_on']] <=> [$b['due_on']]);
        $home['refreshers_due'] = array_slice($due, 0, (int) config('vth.learning.due_refreshers_shown'));
        $home['refreshers_due_total'] = count($due);
        $home['foundation_offers'] = array_slice($offers, 0, (int) config('vth.learning.foundation_offers_shown'));
        $home['practice_offers'] = PracticeOffers::shown($this->practice->forStudent($studentId, $current, $classSubjects, $now, $locale));

        $continue = $this->openRuns->usableOpenRuns($studentId, $current, $now)->first();

        if ($continue !== null) {
            $classSubject = $classSubjects->first(fn (ClassSubject $candidate): bool => $candidate->id === $continue->class_subject_id);

            if ($classSubject !== null) {
                $home['continue_run'] = $this->refs->runSummary($continue, $classSubject, $locale);
            }
        }

        return $home;
    }

    /**
     * The child's own reward summary: total stars, current streak and
     * whether today is already a study day.
     *
     * @return array{stars_total: int, streak: int, studied_today: bool}
     */
    public static function rewardSummary(RewardQueries $rewards, string $studentId, string $today): array
    {
        $dates = $rewards->studyDates($studentId);
        $rest = array_map('intval', (array) config('vth.learning.streak_rest_weekdays'));

        return [
            'stars_total' => $rewards->total($studentId),
            'streak' => StreakCalendar::current($dates, $today, $rest),
            'studied_today' => in_array($today, $dates, true),
        ];
    }
}

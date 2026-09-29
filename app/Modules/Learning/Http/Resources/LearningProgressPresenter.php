<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\LessonProgress;
use App\Modules\Learning\Support\SubjectOverview;
use Illuminate\Support\Facades\DB;

/**
 * LearnerProgress (L3, spec §9.1): per class subject of the current class,
 * the lessons finished out of the placed contents of kind `lesson`, and the
 * concept states over the current curriculum version. Without a current
 * enrolment `current_class` is null and `subjects` is empty.
 */
final class LearningProgressPresenter
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly SubjectOverview $overview,
        private readonly LessonProgress $progress,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forStudent(string $studentId, string $instituteId, string $locale): array
    {
        $today = LearnerClock::today();
        $current = $this->scope->currentEnrollment($studentId, $instituteId);
        $page = ['today' => $today, 'current_class' => ConceptRefPresenter::learnerClass($current), 'subjects' => []];

        if ($current === null) {
            return $page;
        }

        $mastery = DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->get()->keyBy('learning_concept_id')->all();
        $progress = $this->progress->forSessionClass($studentId, $current->session_class_id, $current, LearnerClock::now());
        $finished = $this->progress->finished($studentId, $current->session_class_id);

        foreach ($this->scope->classSubjects($current) as $classSubject) {
            $overview = $this->overview->build($studentId, $classSubject, $current, $mastery, $progress, $finished, $today, $locale);
            $page['subjects'][] = [
                'class_subject_id' => $classSubject->id,
                'subject' => $overview['subject'],
                'lessons' => ['finished' => $overview['lessons_finished'], 'placed' => count($overview['lessons'])],
                'concepts' => $overview['concept_progress'],
            ];
        }

        return $page;
    }
}

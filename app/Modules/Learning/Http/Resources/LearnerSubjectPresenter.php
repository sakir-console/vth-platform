<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Http\Resources\LibraryPresenter;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LessonProgress;
use App\Modules\Learning\Support\PracticeOffers;
use App\Modules\Learning\Support\SubjectOverview;
use Illuminate\Support\Facades\DB;

/**
 * LearnerSubject (L2, spec §9.1): the library's curriculum tree of the
 * class subject (unchanged LibraryPresenter shapes, optionally narrowed to a
 * textbook page), the student's status of every placed content, the concept
 * states over the current version, the refreshers due, the subject's active
 * walk when it is in scope and not stale, the foundation offers and (Phase 5)
 * the mistakes that keep coming back or are fading, with their practice
 * offers.
 */
final class LearnerSubjectPresenter
{
    public function __construct(
        private readonly SubjectOverview $overview,
        private readonly LessonProgress $progress,
        private readonly LessonPlacement $placement,
        private readonly PracticeOffers $practice,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forSubject(string $studentId, StudentEnrollment $current, ClassSubject $classSubject, ?int $textbookPage, string $locale): array
    {
        $now = LearnerClock::now();
        $mastery = DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->get()->keyBy('learning_concept_id')->all();
        $progress = $this->progress->forSessionClass($studentId, $current->session_class_id, $current, $now);
        $finished = $this->progress->finished($studentId, $current->session_class_id);
        $overview = $this->overview->build($studentId, $classSubject, $current, $mastery, $progress, $finished, LearnerClock::today(), $locale);
        $library = LibraryPresenter::subject(
            LibraryPresenter::classSubject($classSubject),
            null,
            $textbookPage,
            $overview['curriculum'],
            $overview['current'],
            $locale,
            $this->placement,
        );
        $statuses = [];

        foreach ($overview['placed'] as $contentId) {
            $statuses[$contentId] = $progress[$contentId] ?? 'new';
        }

        return [
            'class_subject' => $library['class_subject'],
            'textbook_page' => $textbookPage,
            'curriculum' => $library['curriculum'],
            'lesson_progress' => (object) $statuses,
            'concepts' => $overview['concept_progress'],
            'refreshers_due' => $overview['due'],
            'remediation' => $overview['walk'],
            'foundation_offers' => array_slice($overview['offers'], 0, (int) config('vth.learning.foundation_offers_shown')),
            'mistakes' => $this->practice->mistakes($studentId, $current, $classSubject, $now, $locale),
        ];
    }
}

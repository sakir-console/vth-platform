<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Support\Facades\DB;

/**
 * What the learn home, the subject page and the progress page show about
 * one class subject of the student's current class (spec §6.7, §6.8,
 * §6.10, §9.1): the current curriculum version, the placed contents and
 * which of them are lessons, the lessons finished, the concept states over
 * the current version, the refreshers due (with review material), the
 * foundation offers and the subject's active walk when it is in scope and
 * not stale. Reads take no locks.
 */
final class SubjectOverview
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly LessonPlacement $placement,
        private readonly ConceptMaterial $material,
        private readonly FoundationOffers $offers,
    ) {}

    /**
     * @param  array<string, object>  $mastery  the student's L8 rows by concept
     * @param  array<string, string>  $progress  LessonProgress of the session class
     * @param  array<string, true>  $finished  LessonProgress::finished() of the session class
     * @return array{
     *     class_subject: ClassSubject, subject: array<string, mixed>, curriculum: Curriculum|null, current: CurriculumVersion|null, concepts: VersionConcepts|null,
     *     placed: list<string>, lessons: list<string>, lessons_finished: int, due: list<array<string, mixed>>, offers: list<array<string, mixed>>,
     *     concept_progress: list<array<string, mixed>>, counts: array<string, int>, walk: array<string, mixed>|null
     * }
     */
    public function build(string $studentId, ClassSubject $classSubject, StudentEnrollment $current, array $mastery, array $progress, array $finished, string $today, string $locale): array
    {
        $curriculum = $this->scope->curriculum($classSubject);
        $version = $this->scope->currentVersion($curriculum);
        $subject = AcademicPresenter::subject($classSubject->subject);
        $overview = [
            'class_subject' => $classSubject, 'subject' => $subject, 'curriculum' => $curriculum, 'current' => $version, 'concepts' => null,
            'placed' => [], 'lessons' => [], 'lessons_finished' => 0, 'due' => [], 'offers' => [], 'concept_progress' => [],
            'counts' => ['not_started' => 0, 'learning' => 0, 'provisional' => 0, 'mastered' => 0, 'struggling' => 0], 'walk' => null,
        ];

        if ($curriculum === null || $version === null) {
            return $overview;
        }

        $concepts = VersionConcepts::load($version->id);
        $placed = $this->placement->placedContentIds($curriculum->id, $version->id);
        $kinds = $placed === [] ? [] : DB::table('contents')->whereIn('id', $placed)->pluck('kind', 'id')->all();
        $lessons = array_values(array_filter($placed, fn (string $id): bool => ($kinds[$id] ?? null) === 'lesson'));
        $states = array_map(fn (object $row): string => (string) $row->state, $mastery);

        $overview['concepts'] = $concepts;
        $overview['placed'] = $placed;
        $overview['lessons'] = $lessons;
        $overview['lessons_finished'] = count(array_filter($lessons, fn (string $id): bool => isset($finished[$id])));

        foreach ($concepts->ids() as $id) {
            $state = $states[$id] ?? 'not_started';
            $overview['counts'][$state]++;
            $overview['concept_progress'][] = [
                'concept' => $concepts->ref($id, $locale),
                'state' => $state,
                'review_due_on' => isset($mastery[$id]->review_due_on) ? substr((string) $mastery[$id]->review_due_on, 0, 10) : null,
                'has_prerequisites' => $concepts->prerequisites($id) !== [],
            ];
        }

        $overview['due'] = $this->due($classSubject, $subject, $concepts, $mastery, $today, $locale);
        $overview['offers'] = array_map(fn (string $id): array => [
            'class_subject_id' => $classSubject->id,
            'subject' => $subject,
            'concept' => $concepts->ref($id, $locale),
        ], $this->offers->for($studentId, $classSubject, $concepts, $concepts->ids(), $current, $states));
        $overview['walk'] = $this->walk($studentId, $classSubject, $subject, $current, $concepts, $locale);

        return $overview;
    }

    /**
     * The refreshers due in this class subject: concepts of V with a due
     * date on or before today and review material, by due date, V position,
     * id (spec §6.7).
     *
     * @param  array<string, object>  $mastery
     * @param  array<string, mixed>  $subject
     * @return list<array<string, mixed>>
     */
    public function due(ClassSubject $classSubject, array $subject, VersionConcepts $concepts, array $mastery, string $today, string $locale): array
    {
        $due = [];

        foreach ($mastery as $id => $row) {
            $on = $row->review_due_on === null ? null : substr((string) $row->review_due_on, 0, 10);

            if ($on !== null && $on <= $today && $concepts->has((string) $id)) {
                $due[(string) $id] = $on;
            }
        }

        $withMaterial = $this->material->hasReviewMaterial($concepts->curriculumId, $concepts->versionId, array_keys($due));
        $rows = [];

        foreach ($due as $id => $on) {
            if (! isset($withMaterial[$id])) {
                continue;
            }

            $material = $this->material->review($concepts->curriculumId, $concepts->versionId, $id);
            $rows[] = [
                'sort' => [$on, $concepts->position($id), $id],
                'row' => [
                    'class_subject_id' => $classSubject->id,
                    'subject' => $subject,
                    'concept' => $concepts->ref($id, $locale),
                    'due_on' => $on,
                    'estimated_minutes' => $material !== null && $material['mode'] === 'full' && $material['estimated_minutes'] !== null
                        ? $material['estimated_minutes']
                        : (int) config('vth.learning.review_default_minutes'),
                ],
            ];
        }

        usort($rows, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_column($rows, 'row');
    }

    /**
     * The subject's active walk in the current class when it is not stale,
     * as a RemediationSummary.
     *
     * @param  array<string, mixed>  $subject
     * @return array<string, mixed>|null
     */
    private function walk(string $studentId, ClassSubject $classSubject, array $subject, StudentEnrollment $current, VersionConcepts $concepts, string $locale): ?array
    {
        $walk = DB::table('learning_remediations')
            ->where('student_user_id', $studentId)
            ->where('subject_id', $classSubject->subject_id)
            ->where('status', 'active')
            ->where('session_class_id', $current->session_class_id)
            ->where('class_subject_id', $classSubject->id)
            ->where('curriculum_version_id', $concepts->versionId)
            ->first();

        if ($walk === null) {
            return null;
        }

        return [
            'id' => (string) $walk->id,
            'class_subject_id' => $classSubject->id,
            'subject' => $subject,
            'root' => $concepts->ref((string) $walk->root_learning_concept_id, $locale),
            'next_concept' => $walk->current_learning_concept_id === null ? null : $concepts->ref((string) $walk->current_learning_concept_id, $locale),
            'started_at' => LearnerTime::iso($walk->started_at),
        ];
    }
}

<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Http\Resources\LibraryPresenter;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a completed run suggests next (spec §6.10), the first matching row:
 *
 * - a walk run: `continue_remediation` while its walk is active; otherwise
 *   `refresher_tomorrow` when the root has a due date, else
 *   `back_to_subject`;
 * - a concept of the run's questions meets the foundation offer
 *   conditions: `foundation_offer` (the first by version position);
 * - (Phase 5) a run that is neither a practice nor a walk run hit a
 *   misconception that is now `recurring`, with practice material and
 *   available today: `practice_offer`; after a practice run only its focus
 *   concept's due date counts below;
 * - a lesson run passed or read: `next_lesson`, the first content of kind
 *   `lesson` after the run's own content in the library order (first
 *   occurrence of each content, no wrap-around) that is not passed, or
 *   `back_to_subject` when there is none;
 * - a concept of the run's questions has a due date: `refresher_tomorrow`
 *   (the earliest);
 * - otherwise `back_to_subject`.
 *
 * The order is built from placement, so a withdrawn or unplaced content is
 * never named.
 */
final class NextStepResolver
{
    public function __construct(
        private readonly LearnerScope $scope,
        private readonly FoundationOffers $offers,
        private readonly LessonProgress $progress,
        private readonly LessonPlacement $placement,
        private readonly ConceptMaterial $material,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function after(LearningRun $run, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): array
    {
        $back = ['type' => 'back_to_subject', 'class_subject_id' => $run->class_subject_id];
        $mastery = DB::table('learning_concept_mastery')->where('student_user_id', $run->student_user_id)->get()->keyBy('learning_concept_id');

        if ($run->learning_remediation_id !== null) {
            $walk = DB::table('learning_remediations')->where('id', $run->learning_remediation_id)->first();

            if ($walk !== null && $walk->status === 'active') {
                return ['type' => 'continue_remediation', 'remediation_id' => (string) $walk->id];
            }

            $due = $walk === null ? null : ($mastery->get($walk->root_learning_concept_id)?->review_due_on);

            return $due === null ? $back : ['type' => 'refresher_tomorrow', 'class_subject_id' => $run->class_subject_id, 'due_on' => substr((string) $due, 0, 10)];
        }

        $concepts = DB::table('learning_run_questions')->where('learning_run_id', $run->id)->distinct()->pluck('learning_concept_id')
            ->map(fn (mixed $id): string => (string) $id)->all();
        $classSubject = ClassSubject::query()->with(['subject', 'sessionClass.level', 'sessionClass.session'])->find($run->class_subject_id);
        $curriculum = $classSubject === null ? null : $this->scope->curriculum($classSubject);
        $version = $this->scope->currentVersion($curriculum);
        $versionConcepts = $version === null ? null : VersionConcepts::load($version->id);

        if ($classSubject !== null && $versionConcepts !== null && $concepts !== []) {
            $states = $mastery->map(fn (object $row): string => (string) $row->state)->all();
            $offered = $this->offers->for($run->student_user_id, $classSubject, $versionConcepts, $concepts, $current, $states);

            if ($offered !== []) {
                return ['type' => 'foundation_offer', 'class_subject_id' => $run->class_subject_id, 'concept' => $versionConcepts->ref($offered[0], $locale)];
            }
        }

        if ($run->kind->value === 'practice') {
            $concepts = $run->focus_learning_concept_id === null ? $concepts : [$run->focus_learning_concept_id];
        } elseif ($curriculum !== null && $versionConcepts !== null) {
            $practice = $this->practiceOffer($run, $curriculum->id, $versionConcepts, $instant, $locale);

            if ($practice !== null) {
                return $practice;
            }
        }

        if ($run->kind->value === 'lesson' && in_array($run->outcome?->value, ['passed', 'read'], true)) {
            return $classSubject === null || $curriculum === null || $version === null
                ? $back
                : ($this->nextLesson($run, $classSubject, $curriculum->id, $version->id, $current, $instant, $locale) ?? $back);
        }

        $earliest = null;

        foreach ($concepts as $id) {
            $due = $mastery->get($id)?->review_due_on;

            if ($due !== null && ($earliest === null || substr((string) $due, 0, 10) < $earliest)) {
                $earliest = substr((string) $due, 0, 10);
            }
        }

        return $earliest === null ? $back : ['type' => 'refresher_tomorrow', 'class_subject_id' => $run->class_subject_id, 'due_on' => $earliest];
    }

    /**
     * `practice_offer` (Phase 5, spec §5.5 Next step): the misconceptions this
     * run hit, in catalogue order; the first that is now `recurring`, has
     * practice material under V and is available today (the start's steps 6
     * and 7).
     *
     * @return array<string, mixed>|null
     */
    private function practiceOffer(LearningRun $run, string $curriculumId, VersionConcepts $concepts, CarbonImmutable $instant, string $locale): ?array
    {
        $hit = DB::table('learning_misconception_observations')->where('learning_run_id', $run->id)->where('outcome', 'hit')
            ->distinct()->pluck('learning_misconception_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->filter(fn (string $id): bool => $concepts->hasMisconception($id))
            ->sortBy(fn (string $id): array => [$concepts->misconceptionPosition($id), $id])
            ->values()->all();

        if ($hit === []) {
            return null;
        }

        $today = LearnerClock::dateOf($instant, (string) config('vth.learning.timezone'));
        $states = PracticeOffers::states($run->student_user_id, $hit, $today);
        $started = DB::table('learning_runs')->where('student_user_id', $run->student_user_id)->where('kind', 'practice')->where('started_on', $today)
            ->pluck('focus_misconception_id')->map(fn (mixed $id): string => (string) $id)->all();

        if (count($started) >= (int) config('vth.practice.per_day')) {
            return null;
        }

        foreach ($hit as $misconceptionId) {
            if (($states[$misconceptionId]['state'] ?? null) !== 'recurring'
                || count(array_keys($started, $misconceptionId, true)) >= (int) config('vth.practice.per_misconception_per_day')
                || $this->material->practice($curriculumId, $concepts->versionId, $misconceptionId) === null) {
                continue;
            }

            return [
                'type' => 'practice_offer',
                'class_subject_id' => $run->class_subject_id,
                'misconception' => $concepts->learnerMisconception($misconceptionId, $locale),
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function nextLesson(LearningRun $run, ClassSubject $classSubject, string $curriculumId, string $versionId, ?StudentEnrollment $current, CarbonImmutable $instant, string $locale): ?array
    {
        $curriculum = $this->scope->curriculum($classSubject);
        $library = LibraryPresenter::subject(LibraryPresenter::classSubject($classSubject), null, null, $curriculum, $this->scope->currentVersion($curriculum), $locale, $this->placement)['curriculum'];

        if ($library === null) {
            return null;
        }

        $order = [];

        foreach ($library['chapters'] as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                foreach ($topic['lessons'] as $lesson) {
                    $order[$lesson['content_id']] ??= $lesson['kind'];
                }
            }
        }

        foreach ($library['concept_lessons'] as $group) {
            foreach ($group['lessons'] as $lesson) {
                $order[$lesson['content_id']] ??= $lesson['kind'];
            }
        }

        $statuses = $this->progress->forSessionClass($run->student_user_id, $run->session_class_id, $current, $instant);
        $after = false;

        foreach ($order as $contentId => $kind) {
            if ($contentId === $run->content_id) {
                $after = true;

                continue;
            }

            if ($after && $kind === 'lesson' && ($statuses[$contentId] ?? 'new') !== 'passed') {
                $versionIdOfNext = $this->placement->placedVersionId($curriculumId, $versionId, (string) $contentId);
                $next = $versionIdOfNext === null ? null : ContentVersion::query()->with('content')->find($versionIdOfNext);

                if ($next === null) {
                    continue;
                }

                $snapshot = ContentSnapshot::load($next);
                $lang = LearnerDelivery::locale($next, $snapshot, $locale);

                return [
                    'type' => 'next_lesson',
                    'class_subject_id' => $run->class_subject_id,
                    'content_id' => (string) $contentId,
                    'title' => $snapshot['title'][$lang] ?? '',
                    'lang' => $lang,
                ];
            }
        }

        return null;
    }
}

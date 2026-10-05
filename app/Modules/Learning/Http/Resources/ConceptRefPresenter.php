<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerDelivery;
use App\Modules\Learning\Support\LearnerTime;
use App\Modules\Learning\Support\VersionConcepts;

/**
 * The small shared learner shapes of §9.1: ConceptRef (curriculum text in
 * the curriculum's resolved language), LearnerClass and RunSummary. Each
 * curriculum version's outline is read once per presenter.
 */
final class ConceptRefPresenter
{
    /** @var array<string, VersionConcepts> */
    private array $versions = [];

    public function version(string $versionId): VersionConcepts
    {
        return $this->versions[$versionId] ??= VersionConcepts::load($versionId);
    }

    /**
     * A ConceptRef in a curriculum version, or null outside it.
     *
     * @return array<string, mixed>|null
     */
    public function ref(string $versionId, ?string $conceptId, string $requestedLocale): ?array
    {
        return $conceptId === null ? null : $this->version($versionId)->ref($conceptId, $requestedLocale);
    }

    /**
     * A LearnerMisconception (the reviewed learner title only, D-228) from a
     * curriculum version's catalogue, or null.
     *
     * @return array{learning_misconception_id: string, learner_title: string, lang: string}|null
     */
    public function misconception(string $versionId, ?string $misconceptionId, string $requestedLocale): ?array
    {
        return $misconceptionId === null ? null : $this->version($versionId)->learnerMisconception($misconceptionId, $requestedLocale);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function learnerClass(?StudentEnrollment $enrollment): ?array
    {
        if ($enrollment === null) {
            return null;
        }

        $enrollment->loadMissing(['session', 'sessionClass.level', 'section']);

        return [
            'enrollment_id' => $enrollment->id,
            'session' => ['id' => $enrollment->session->id, 'name' => $enrollment->session->name],
            'level' => AcademicPresenter::level($enrollment->sessionClass->level),
            'section' => ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
        ];
    }

    /**
     * A RunSummary of an open usable run.
     *
     * @return array<string, mixed>
     */
    public function runSummary(LearningRun $run, ClassSubject $classSubject, string $requestedLocale): array
    {
        $version = ContentVersion::query()->with('content')->findOrFail($run->content_version_id);
        $snapshot = ContentSnapshot::load($version);
        $locale = LearnerDelivery::locale($version, $snapshot, $requestedLocale);

        return [
            'id' => $run->id,
            'kind' => $run->kind->value,
            'class_subject_id' => $run->class_subject_id,
            'subject' => AcademicPresenter::subject($classSubject->subject),
            'content_id' => $run->content_id,
            'title' => $snapshot['title'][$locale] ?? '',
            'lang' => $locale,
            'focus_concept' => $this->ref($run->curriculum_version_id, $run->focus_learning_concept_id, $requestedLocale),
            'focus_misconception' => $this->misconception($run->curriculum_version_id, $run->focus_misconception_id, $requestedLocale),
            'last_activity_at' => LearnerTime::iso($run->last_activity_at),
        ];
    }
}

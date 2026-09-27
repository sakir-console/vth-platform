<?php

namespace App\Modules\Content\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Support\InstructorClassScope;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the institute library may show (spec §4.5, §6.2 routes 32–38).
 *
 * Authorization comes first, through CurrentInstitute: the academics
 * permission, then the content permission, so a paused `academics` feature
 * is named before a paused `content_library` one.
 *
 * - Institute Admin: active class subjects of the institute whose session
 *   class is active and whose session is draft or active.
 * - Instructor: the caller's own active assignment
 *   (InstructorClassScope, the same scope as the roster); the class
 *   subject is the assignment's.
 *
 * The curriculum of a class subject is the one of its level and subject;
 * only its current published version is served. A lesson is reachable only
 * when it belongs to that curriculum and is placed under the current
 * version (§5.9); a medium only when that placed published version
 * references it and it is stored. Anything else is 404. Reads take no locks.
 */
final class LibraryScope
{
    public function __construct(private readonly LessonPlacement $placement) {}

    public static function authorizeLibrary(CurrentInstitute $context): void
    {
        $context->authorize(PermissionKey::InstituteAcademicStructureView);
        $context->authorize(PermissionKey::InstituteContentLibraryView);
    }

    public static function authorizeAssigned(CurrentInstitute $context): void
    {
        $context->authorize(PermissionKey::InstituteAssignedClassesView);
        $context->authorize(PermissionKey::InstituteAssignedContentView);
    }

    /**
     * The class subjects an Institute Admin sees in the library.
     *
     * @return Builder<ClassSubject>
     */
    public function adminClassSubjects(CurrentInstitute $context): Builder
    {
        return ClassSubject::query()
            ->where('institute_id', $context->institute->id)
            ->where('status', AcademicRecordStatus::Active)
            ->whereHas('sessionClass', fn (Builder $class) => $class->where('status', AcademicRecordStatus::Active))
            ->whereIn('academic_session_id', AcademicSession::query()
                ->select('id')
                ->where('institute_id', $context->institute->id)
                ->whereIn('status', [AcademicSessionStatus::Draft->value, AcademicSessionStatus::Active->value]));
    }

    public function adminClassSubject(CurrentInstitute $context, string $classSubjectId): ClassSubject
    {
        return $this->adminClassSubjects($context)->whereKey(strtolower($classSubjectId))->first()
            ?? throw new NotFoundHttpException;
    }

    public function assignment(CurrentInstitute $context, string $assignmentId): InstructorAssignment
    {
        return InstructorClassScope::activeAssignments($context)
            ->whereKey(strtolower($assignmentId))
            ->with(['section', 'classSubject'])
            ->first() ?? throw new NotFoundHttpException;
    }

    public function curriculum(ClassSubject $classSubject): ?Curriculum
    {
        return Curriculum::query()
            ->where('academic_level_id', $classSubject->academic_level_id)
            ->where('subject_id', $classSubject->subject_id)
            ->first();
    }

    public function currentVersion(?Curriculum $curriculum): ?CurriculumVersion
    {
        return $curriculum === null ? null : AnchorMapper::current($curriculum->id);
    }

    /**
     * The placed published version of a lesson of the class subject's
     * curriculum under its current version, with that version and the
     * lesson's topic placement (null for a concept-anchored lesson).
     *
     * @return array{current: CurriculumVersion, version: ContentVersion, topic: object{topic_id: string, exercise_id: string|null}|null}
     */
    public function lesson(ClassSubject $classSubject, string $contentId): array
    {
        $contentId = strtolower($contentId);
        $curriculum = $this->curriculum($classSubject) ?? throw new NotFoundHttpException;
        $current = $this->currentVersion($curriculum) ?? throw new NotFoundHttpException;
        $topic = $this->placement->topicPlacements($curriculum->id, $current->id, $contentId)->first();
        $versionId = $topic?->content_version_id ?? $this->placement->placedVersionId($curriculum->id, $current->id, $contentId);

        if ($versionId === null) {
            throw new NotFoundHttpException;
        }

        $version = ContentVersion::query()->with('content')->find($versionId) ?? throw new NotFoundHttpException;

        return ['current' => $current, 'version' => $version, 'topic' => $topic];
    }

    /**
     * A stored medium referenced by the placed published version of the
     * lesson, as a block image or a translation's audio.
     */
    public function media(ClassSubject $classSubject, string $contentId, string $mediaId): MediaAsset
    {
        $mediaId = strtolower($mediaId);
        $version = $this->lesson($classSubject, $contentId)['version'];

        if (! in_array($mediaId, ContentSnapshot::mediaIds(ContentSnapshot::load($version)), true)) {
            throw new NotFoundHttpException;
        }

        return MediaAsset::query()
            ->whereKey($mediaId)
            ->where('status', MediaStatus::Stored)
            ->first() ?? throw new NotFoundHttpException;
    }
}

<?php

namespace App\Modules\Academic\Http\Resources;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Support\AcademicUsage;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;

/**
 * Academic structure for Institute Admin pages. Counts are of live (planned
 * and active) enrollments and assignments only; no student data appears here.
 */
final class AcademicPresenter
{
    /**
     * @return array{levels: list<array<string, mixed>>}
     */
    public static function catalog(): array
    {
        return [
            'levels' => AcademicLevel::query()
                ->where('status', 'active')
                ->with('subjects')
                ->orderBy('sort_order')
                ->get()
                ->map(fn (AcademicLevel $level) => [
                    ...self::level($level),
                    'subjects' => $level->subjects
                        ->where('status', 'active')
                        ->map(fn (Subject $subject) => [...self::subject($subject), 'is_compulsory' => (bool) $subject->getRelationValue('pivot')->is_compulsory])
                        ->values()
                        ->all(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function level(AcademicLevel $level): array
    {
        return ['id' => $level->id, 'key' => $level->key, 'level_number' => $level->level_number, 'name' => $level->name, 'name_en' => $level->name_en];
    }

    /**
     * @return array<string, mixed>
     */
    public static function subject(Subject $subject): array
    {
        return ['id' => $subject->id, 'key' => $subject->key, 'name' => $subject->name, 'name_en' => $subject->name_en];
    }

    /**
     * @return array<string, mixed>
     */
    public static function sessionSummary(AcademicSession $session): array
    {
        return [
            'id' => $session->id,
            'name' => $session->name,
            'starts_on' => $session->starts_on->toDateString(),
            'ends_on' => $session->ends_on->toDateString(),
            'status' => $session->status->value,
            'version' => $session->version,
            'activated_at' => $session->activated_at?->toIso8601String(),
            'closed_at' => $session->closed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function sessionDetail(AcademicSession $session, CurrentInstitute $context): array
    {
        $manage = $context->can(PermissionKey::InstituteAcademicStructureManage);
        $open = $session->status !== AcademicSessionStatus::Closed;
        $enrollments = AcademicUsage::enrollmentCounts($session->id);
        $sectionAssignments = AcademicUsage::assignmentCounts($session->id, 'class_section_id');
        $subjectAssignments = AcademicUsage::assignmentCounts($session->id, 'class_subject_id');

        $classes = SessionClass::query()
            ->where('academic_session_id', $session->id)
            ->with(['level', 'sections', 'subjects.subject'])
            ->get()
            ->sortBy(fn (SessionClass $class) => [$class->status === AcademicRecordStatus::Active ? 0 : 1, $class->level->sort_order])
            ->values();

        $totals = ['planned' => 0, 'active' => 0];

        foreach ($enrollments as $counts) {
            $totals['planned'] += $counts['planned'] ?? 0;
            $totals['active'] += $counts['active'] ?? 0;
        }

        return [
            ...self::sessionSummary($session),
            'allowed_actions' => [
                'update' => $manage && $open,
                'activate' => $manage && $session->status === AcademicSessionStatus::Draft,
                'close' => $manage && $open,
                'add_class' => $manage && $open,
            ],
            'enrollments' => $totals,
            'classes' => $classes->map(fn (SessionClass $class) => self::classSummary($class, $manage && $open, $enrollments, $sectionAssignments, $subjectAssignments))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function classDetail(SessionClass $class, CurrentInstitute $context): array
    {
        $class->loadMissing(['session', 'level.subjects', 'sections', 'subjects.subject']);
        $session = $class->session;
        $writable = $context->can(PermissionKey::InstituteAcademicStructureManage) && $session->status !== AcademicSessionStatus::Closed;
        $offered = $class->subjects->where('status', AcademicRecordStatus::Active)->pluck('subject_id')->all();

        return [
            ...self::classSummary(
                $class,
                $writable,
                AcademicUsage::enrollmentCounts($session->id),
                AcademicUsage::assignmentCounts($session->id, 'class_section_id'),
                AcademicUsage::assignmentCounts($session->id, 'class_subject_id'),
            ),
            'session' => self::sessionSummary($session),
            'available_subjects' => $class->level->subjects
                ->where('status', 'active')
                ->reject(fn (Subject $subject) => in_array($subject->id, $offered, true))
                ->map(fn (Subject $subject) => self::subject($subject))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function sectionDetail(ClassSection $section, CurrentInstitute $context): array
    {
        $section->loadMissing(['session', 'sessionClass.level', 'sessionClass.subjects.subject']);
        $session = $section->session;
        $writable = $context->can(PermissionKey::InstituteAcademicStructureManage) && $session->status !== AcademicSessionStatus::Closed;
        $active = $section->status === AcademicRecordStatus::Active;
        $assignments = AcademicUsage::assignmentCounts($session->id, 'class_section_id');

        return [
            ...self::sectionSummary($section, AcademicUsage::enrollmentCounts($session->id), $assignments),
            'allowed_actions' => ['rename' => $writable && $active, 'archive' => $writable && $active],
            'session' => self::sessionSummary($session),
            'class' => [
                'id' => $section->sessionClass->id,
                'status' => $section->sessionClass->status->value,
                'level' => self::level($section->sessionClass->level),
            ],
            'subjects' => $section->sessionClass->subjects
                ->where('status', AcademicRecordStatus::Active)
                ->sortBy(fn (ClassSubject $subject) => $subject->subject->sort_order)
                ->map(fn (ClassSubject $subject) => ['id' => $subject->id, 'subject' => self::subject($subject->subject)])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $enrollments
     * @param  array<string, array<string, int>>  $sectionAssignments
     * @param  array<string, array<string, int>>  $subjectAssignments
     * @return array<string, mixed>
     */
    private static function classSummary(SessionClass $class, bool $writable, array $enrollments, array $sectionAssignments, array $subjectAssignments): array
    {
        $active = $class->status === AcademicRecordStatus::Active;

        return [
            'id' => $class->id,
            'status' => $class->status->value,
            'version' => $class->version,
            'level' => self::level($class->level),
            'allowed_actions' => [
                'archive' => $writable && $active,
                'add_section' => $writable && $active,
                'add_subject' => $writable && $active,
            ],
            'sections' => $class->sections
                ->sortBy(fn (ClassSection $section) => [$section->status === AcademicRecordStatus::Active ? 0 : 1, $section->sort_order, $section->name])
                ->map(fn (ClassSection $section) => self::sectionSummary($section, $enrollments, $sectionAssignments))
                ->values()
                ->all(),
            'subjects' => $class->subjects
                ->sortBy(fn (ClassSubject $subject) => [$subject->status === AcademicRecordStatus::Active ? 0 : 1, $subject->subject->sort_order])
                ->map(fn (ClassSubject $subject) => [
                    'id' => $subject->id,
                    'status' => $subject->status->value,
                    'version' => $subject->version,
                    'subject' => self::subject($subject->subject),
                    'assignments' => AcademicUsage::countFor($subjectAssignments, $subject->id),
                    'allowed_actions' => ['archive' => $writable && $active && $subject->status === AcademicRecordStatus::Active],
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $enrollments
     * @param  array<string, array<string, int>>  $assignments
     * @return array<string, mixed>
     */
    private static function sectionSummary(ClassSection $section, array $enrollments, array $assignments): array
    {
        return [
            'id' => $section->id,
            'name' => $section->name,
            'status' => $section->status->value,
            'version' => $section->version,
            'enrollments' => AcademicUsage::countFor($enrollments, $section->id),
            'assignments' => AcademicUsage::countFor($assignments, $section->id),
        ];
    }
}

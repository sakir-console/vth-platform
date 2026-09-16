<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\Academic\Support\AcademicUsage;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Classes, sections and class subjects of a draft or active session. Every
 * change holds the session shared (so a concurrent closure waits), locks the
 * class before its sections and subjects, re-checks the admin, and refuses
 * closed sessions and archived records. Archiving is refused while planned
 * or active enrollments or assignments use the record.
 */
final class ManageAcademicStructure
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Adds a level to the session with its compulsory catalog subjects.
     */
    public function addClass(User $admin, string $instituteId, string $sessionId, string $levelId): SessionClass
    {
        return $this->unique(fn (): SessionClass => $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $levelId): SessionClass {
            $session = $this->locks->writableSession($instituteId, $sessionId);
            $level = AcademicLevel::query()->whereKey($levelId)->where('status', 'active')->with('subjects')->firstOrFail();
            $this->recheck($admin, $instituteId);

            $class = new SessionClass;
            $class->forceFill([
                'institute_id' => $instituteId,
                'academic_session_id' => $session->id,
                'academic_level_id' => $level->id,
                'status' => AcademicRecordStatus::Active,
                'created_by_user_id' => $admin->id,
            ])->save();

            foreach ($level->subjects->filter(fn ($subject) => (bool) $subject->pivot->is_compulsory) as $subject) {
                $this->newClassSubject($admin, $class, $subject->id);
            }

            $this->audit->record('session_class.added', $admin, 'session_class', $class->id, ['academic_session_id' => $session->id, 'academic_level_id' => $level->id], $instituteId);

            return $class;
        }));
    }

    public function archiveClass(User $admin, string $instituteId, string $classId, int $version): SessionClass
    {
        $sessionId = AcademicLocks::find(SessionClass::class, $instituteId, $classId)->academic_session_id;

        return $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $classId, $version): SessionClass {
            $session = $this->locks->writableSession($instituteId, $sessionId);
            $class = $this->locks->sessionClass($session, $classId, forUpdate: true);
            AcademicLocks::assertActive($class);
            AcademicLocks::assertVersion($class, $version);
            ClassSection::query()->where('session_class_id', $class->id)->orderBy('id')->lockForUpdate()->get(['id']);
            ClassSubject::query()->where('session_class_id', $class->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $this->recheck($admin, $instituteId);

            if (AcademicUsage::isInUse('session_class_id', $class->id)) {
                throw new RefusedRequest(ApiErrorCode::AcademicStructureInUse, 422);
            }

            $archive = ['status' => AcademicRecordStatus::Archived->value, 'archived_at' => now(), 'archived_by_user_id' => $admin->id, 'version' => DB::raw('version + 1'), 'updated_at' => now()];
            ClassSection::query()->where('session_class_id', $class->id)->where('status', AcademicRecordStatus::Active)->update($archive);
            ClassSubject::query()->where('session_class_id', $class->id)->where('status', AcademicRecordStatus::Active)->update($archive);
            $class->forceFill(['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $admin->id, 'version' => $class->version + 1])->save();

            $this->audit->record('session_class.archived', $admin, 'session_class', $class->id, ['academic_session_id' => $session->id, 'version' => $class->version], $instituteId);

            return $class;
        });
    }

    public function addSection(User $admin, string $instituteId, string $classId, string $name): ClassSection
    {
        $sessionId = AcademicLocks::find(SessionClass::class, $instituteId, $classId)->academic_session_id;

        return $this->unique(fn (): ClassSection => $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $classId, $name): ClassSection {
            $session = $this->locks->writableSession($instituteId, $sessionId);
            $class = $this->locks->sessionClass($session, $classId);
            AcademicLocks::assertActive($class);
            $this->recheck($admin, $instituteId);

            $section = new ClassSection;
            $section->forceFill([
                'institute_id' => $instituteId,
                'academic_session_id' => $session->id,
                'session_class_id' => $class->id,
                'name' => $name,
                'sort_order' => ClassSection::query()->where('session_class_id', $class->id)->count(),
                'status' => AcademicRecordStatus::Active,
                'created_by_user_id' => $admin->id,
            ])->save();

            $this->audit->record('class_section.added', $admin, 'class_section', $section->id, ['session_class_id' => $class->id], $instituteId);

            return $section;
        }), 'name');
    }

    public function renameSection(User $admin, string $instituteId, string $sectionId, string $name, int $version): ClassSection
    {
        $found = AcademicLocks::find(ClassSection::class, $instituteId, $sectionId);

        return $this->unique(fn (): ClassSection => $this->transaction->run(function () use ($admin, $instituteId, $found, $name, $version): ClassSection {
            $session = $this->locks->writableSession($instituteId, $found->academic_session_id);
            $this->locks->sessionClass($session, $found->session_class_id);
            $section = $this->locks->section($session, $found->id, forUpdate: true);
            AcademicLocks::assertActive($section);
            AcademicLocks::assertVersion($section, $version);
            $this->recheck($admin, $instituteId);

            $section->forceFill(['name' => $name, 'version' => $section->version + 1])->save();
            $this->audit->record('class_section.renamed', $admin, 'class_section', $section->id, ['version' => $section->version], $instituteId);

            return $section;
        }), 'name');
    }

    public function archiveSection(User $admin, string $instituteId, string $sectionId, int $version): ClassSection
    {
        $found = AcademicLocks::find(ClassSection::class, $instituteId, $sectionId);

        return $this->transaction->run(function () use ($admin, $instituteId, $found, $version): ClassSection {
            $session = $this->locks->writableSession($instituteId, $found->academic_session_id);
            $this->locks->sessionClass($session, $found->session_class_id);
            $section = $this->locks->section($session, $found->id, forUpdate: true);
            AcademicLocks::assertActive($section);
            AcademicLocks::assertVersion($section, $version);
            $this->recheck($admin, $instituteId);

            if (AcademicUsage::isInUse('class_section_id', $section->id)) {
                throw new RefusedRequest(ApiErrorCode::AcademicStructureInUse, 422);
            }

            $section->forceFill(['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $admin->id, 'version' => $section->version + 1])->save();
            $this->audit->record('class_section.archived', $admin, 'class_section', $section->id, ['version' => $section->version], $instituteId);

            return $section;
        });
    }

    /**
     * Adds a subject the class's level offers, or reactivates it if archived.
     */
    public function addSubject(User $admin, string $instituteId, string $classId, string $subjectId): ClassSubject
    {
        $sessionId = AcademicLocks::find(SessionClass::class, $instituteId, $classId)->academic_session_id;

        return $this->unique(fn (): ClassSubject => $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $classId, $subjectId): ClassSubject {
            $session = $this->locks->writableSession($instituteId, $sessionId);
            $class = $this->locks->sessionClass($session, $classId);
            AcademicLocks::assertActive($class);

            if (! DB::table('academic_level_subjects')->where('academic_level_id', $class->academic_level_id)->where('subject_id', $subjectId)->exists()) {
                throw new RefusedRequest(ApiErrorCode::AcademicStructureSubjectNotOffered, 422);
            }

            $existing = ClassSubject::query()->where('session_class_id', $class->id)->where('subject_id', $subjectId)->lockForUpdate()->first();
            $this->recheck($admin, $instituteId);

            if ($existing?->status === AcademicRecordStatus::Active) {
                throw new RefusedRequest(ApiErrorCode::AcademicStructureDuplicate, 422, ['field' => 'subject_id']);
            }

            if ($existing !== null) {
                $existing->forceFill(['status' => AcademicRecordStatus::Active, 'archived_at' => null, 'archived_by_user_id' => null, 'version' => $existing->version + 1])->save();
                $this->audit->record('class_subject.reactivated', $admin, 'class_subject', $existing->id, ['session_class_id' => $class->id, 'subject_id' => $subjectId], $instituteId);

                return $existing;
            }

            $classSubject = $this->newClassSubject($admin, $class, $subjectId);
            $this->audit->record('class_subject.added', $admin, 'class_subject', $classSubject->id, ['session_class_id' => $class->id, 'subject_id' => $subjectId], $instituteId);

            return $classSubject;
        }), 'subject_id');
    }

    public function archiveSubject(User $admin, string $instituteId, string $classSubjectId, int $version): ClassSubject
    {
        $found = AcademicLocks::find(ClassSubject::class, $instituteId, $classSubjectId);

        return $this->transaction->run(function () use ($admin, $instituteId, $found, $version): ClassSubject {
            $session = $this->locks->writableSession($instituteId, $found->academic_session_id);
            $this->locks->sessionClass($session, $found->session_class_id);
            $classSubject = $this->locks->classSubject($session, $found->id, forUpdate: true);
            AcademicLocks::assertActive($classSubject);
            AcademicLocks::assertVersion($classSubject, $version);
            $this->recheck($admin, $instituteId);

            if (AcademicUsage::isInUse('class_subject_id', $classSubject->id)) {
                throw new RefusedRequest(ApiErrorCode::AcademicStructureInUse, 422);
            }

            $classSubject->forceFill(['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $admin->id, 'version' => $classSubject->version + 1])->save();
            $this->audit->record('class_subject.archived', $admin, 'class_subject', $classSubject->id, ['version' => $classSubject->version], $instituteId);

            return $classSubject;
        });
    }

    private function newClassSubject(User $admin, SessionClass $class, string $subjectId): ClassSubject
    {
        $classSubject = new ClassSubject;
        $classSubject->forceFill([
            'institute_id' => $class->institute_id,
            'academic_session_id' => $class->academic_session_id,
            'session_class_id' => $class->id,
            'academic_level_id' => $class->academic_level_id,
            'subject_id' => $subjectId,
            'status' => AcademicRecordStatus::Active,
            'created_by_user_id' => $admin->id,
        ])->save();

        return $classSubject;
    }

    private function recheck(User $admin, string $instituteId): void
    {
        $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteAcademicStructureManage);
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function unique(callable $write, string $field = 'academic_level_id'): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureDuplicate, 422, ['field' => $field]);
        }
    }
}

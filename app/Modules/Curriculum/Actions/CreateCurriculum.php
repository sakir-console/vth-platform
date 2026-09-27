<?php

namespace App\Modules\Curriculum\Actions;

use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Support\CurriculumLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Starts the curriculum of a catalog offering (level × subject). One per
 * offering: the unique key is the backstop against a concurrent creation.
 */
final class CreateCurriculum
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $actor, string $levelId, string $subjectId): Curriculum
    {
        try {
            return $this->transaction->run(function () use ($actor, $levelId, $subjectId): Curriculum {
                $this->locks->recheck($actor, PermissionKey::PlatformCurriculumAuthor);

                if (! DB::table('academic_level_subjects')->where('academic_level_id', $levelId)->where('subject_id', $subjectId)->exists()) {
                    throw new RefusedRequest(ApiErrorCode::AcademicStructureSubjectNotOffered, 422);
                }

                $existing = Curriculum::query()->where('academic_level_id', $levelId)->where('subject_id', $subjectId)->value('id');

                if ($existing !== null) {
                    throw new RefusedRequest(ApiErrorCode::CurriculumDuplicate, 422, ['curriculum_id' => $existing]);
                }

                $curriculum = new Curriculum;
                $curriculum->forceFill([
                    'academic_level_id' => $levelId,
                    'subject_id' => $subjectId,
                    'created_by_user_id' => $actor->id,
                ])->save();

                $this->audit->record('curriculum.created', $actor, 'curriculum', $curriculum->id, [
                    'curriculum_id' => $curriculum->id,
                    'academic_level_id' => $levelId,
                    'subject_id' => $subjectId,
                ]);

                return $curriculum;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'curricula_offering_unique')) {
                $existing = Curriculum::query()->where('academic_level_id', $levelId)->where('subject_id', $subjectId)->value('id');

                throw new RefusedRequest(ApiErrorCode::CurriculumDuplicate, 422, ['curriculum_id' => $existing]);
            }

            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }
}

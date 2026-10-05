<?php

namespace App\Modules\Assessment\Support;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Maps a unique-key race of a teacher writer after its rollback (spec §6.6),
 * modelled on LearningIdempotency. Teacher writers share only shared locks
 * up to the assessment row, so two creates with one key can both pass the
 * plain replay read:
 *
 * - `assessments_create_key_unique` → the transaction runs once more and
 *   finds the committed draft (200 replayed); a unique race inside that
 *   re-run answers 409 resource.conflict, never a third attempt;
 * - `assessment_paper_sheets_student_unique` (two first saves of one
 *   child) → 409 resource.conflict with the committed sheet's `version`,
 *   read after the rollback;
 * - any other unique → 409 resource.conflict.
 *
 * Nothing surfaces as a 500.
 */
final class AssessmentIdempotency
{
    /**
     * @template T
     *
     * @param  Closure(): T  $attempt
     * @param  (Closure(): (int|null))|null  $sheetVersion  the committed sheet's version, for a sheet race
     * @return T
     */
    public static function afterUniqueViolation(UniqueConstraintViolationException $exception, Closure $attempt, ?Closure $sheetVersion = null): mixed
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'assessments_create_key_unique')) {
            try {
                return $attempt();
            } catch (UniqueConstraintViolationException) {
                throw new RefusedRequest(ApiErrorCode::Conflict, 409);
            }
        }

        if (str_contains($message, 'assessment_paper_sheets_student_unique')) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $sheetVersion === null ? null : $sheetVersion()]);
        }

        throw new RefusedRequest(ApiErrorCode::Conflict, 409);
    }
}

<?php

namespace App\Modules\Learning\Support;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Maps a unique-key race of a learner write after its rollback (spec §7.5).
 * Under the profile lock these races are backstops only: every writer of
 * one student is serialised, and its plain reads of the student's own rows
 * are exact. A race on a key the writer replays by (a start key, a request
 * key, the open run of a target, one answer per drawn question, one active
 * walk per subject) re-runs the command in a fresh transaction, which then
 * finds the committed row and replays, resumes or refuses exactly as a
 * later request would. A race on a reward ledger key, or on any other
 * index, answers 409 resource.conflict.
 */
final class LearningIdempotency
{
    private const REPLAYED = [
        'learning_runs_open_unique',
        'learning_runs_start_key_unique',
        'learning_responses_key_unique',
        'learning_confusions_key_unique',
        'learning_remediations_start_key_unique',
        'learning_responses_question_unique',
        'learning_remediations_active_unique',
        // Phase 5 student assessment writers (§6.6), under the same profile lock.
        'assessment_attempts_student_unique',
        'assessment_attempts_start_key_unique',
        'assessment_answers_item_unique',
        'assessment_answers_key_unique',
    ];

    /**
     * @template T
     *
     * @param  Closure(): T  $replay
     * @return T
     */
    public static function afterUniqueViolation(UniqueConstraintViolationException $exception, Closure $replay): mixed
    {
        foreach (self::REPLAYED as $index) {
            if (str_contains($exception->getMessage(), $index)) {
                return $replay();
            }
        }

        throw new RefusedRequest(ApiErrorCode::Conflict, 409);
    }
}

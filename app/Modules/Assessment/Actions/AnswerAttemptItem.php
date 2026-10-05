<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentAttempt;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Assessment\Support\AttemptQuestions;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Assessment\Support\StudentAssessmentScope;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Support\GameGrader;
use App\Modules\Learning\Support\Graded;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\RunTransitions;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * S4: the child's one final answer to an item of their own attempt (spec
 * §4.5, §5.6, §6.4 S4, §6.6, D-208, D-227). Under the child's profile lock:
 *
 * 1. W0, then the check locked shared in scope for the current enrolment
 *    (404), then the child's attempt (a plain read, exact under the profile
 *    lock; none → 404) FOR UPDATE by primary key: the assessment S comes
 *    before the attempt X, as the lock order requires;
 * 2. the request-key replay: the same item and answer → 200 replayed;
 *    anything else → 422 learning.key_reused;
 * 3. an attempt handed in, or a check no longer open → 409
 *    assessment.attempt_closed + status;
 * 4. the item must be one of this check's (422 at `item_id`) and not voided
 *    (409 assessment.item_unavailable + item_id);
 * 5. already answered: the identical answer is a replay, another one 409
 *    assessment.item_answered + item_id;
 * 6. graded on the server by shown keys (GameGrader, the seed
 *    "{attempt_id}|{item_id}"); only the field the item's type needs (422
 *    at the field);
 * 7. the append-only answer, then the attempt's `last_activity_at`.
 *
 * The response never carries correctness. No evidence, observation, star
 * or streak day is written (D-210).
 */
final class AnswerAttemptItem
{
    private const FIELDS = ['option_key', 'number', 'arrangement'];

    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly StudentAssessmentScope $scope,
    ) {}

    /**
     * @param  array{option_key?: int, number?: int|string, arrangement?: list<int>}  $answer
     * @return array{assessment: Assessment, attempt: AssessmentAttempt, item: AssessmentItem, enrollment: StudentEnrollment, now: CarbonImmutable, replayed: bool}
     */
    public function handle(User $student, string $instituteId, string $assessmentId, string $itemId, array $answer, string $requestKey): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $assessmentId, $itemId, $answer, $requestKey): array {
            $assessment = $this->scope->lockedAssessment($current, $assessmentId);
            $attemptId = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->where('student_user_id', $student->id)->value('id');

            if ($attemptId === null) {
                throw new NotFoundHttpException;
            }

            $attempt = AssessmentAttempt::query()->whereKey($attemptId)->lockForUpdate()->firstOrFail();
            $result = fn (string $answeredItemId, bool $replayed): array => [
                'assessment' => $assessment,
                'attempt' => AssessmentAttempt::query()->findOrFail($attempt->id),
                'item' => AssessmentItem::query()->findOrFail($answeredItemId),
                'enrollment' => $current,
                'now' => $now,
                'replayed' => $replayed,
            ];

            $stored = DB::table('assessment_answers')->where('assessment_attempt_id', $attempt->id)->where('request_key', $requestKey)->first();

            if ($stored !== null) {
                $storedItem = AssessmentItem::query()->findOrFail((string) $stored->assessment_item_id);

                if ($storedItem->id !== $itemId || ! $this->identical($attempt->id, $storedItem, $stored, $answer)) {
                    throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
                }

                return $result($storedItem->id, true);
            }

            $date = RunTransitions::date($now);
            $phase = AssessmentPhase::forStudent($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), $date)->value;

            if ($attempt->status->value === 'submitted' || $phase !== 'open') {
                throw new RefusedRequest(ApiErrorCode::AssessmentAttemptClosed, 409, ['status' => $attempt->status->value === 'submitted' ? 'submitted' : 'ended']);
            }

            $item = AssessmentItem::query()->whereKey($itemId)->where('assessment_id', $assessment->id)->first();

            if ($item === null) {
                throw ValidationException::withMessages(['item_id' => [(string) __('assessment.validation.item_not_in_assessment')]]);
            }

            if (AttemptQuestions::voided([$item])[$item->id] ?? true) {
                throw new RefusedRequest(ApiErrorCode::AssessmentItemUnavailable, 409, ['item_id' => $item->id]);
            }

            $answered = DB::table('assessment_answers')->where('assessment_attempt_id', $attempt->id)->where('assessment_item_id', $item->id)->first();

            if ($answered !== null) {
                if (! $this->identical($attempt->id, $item, $answered, $answer)) {
                    throw new RefusedRequest(ApiErrorCode::AssessmentItemAnswered, 409, ['item_id' => $item->id]);
                }

                return $result($item->id, true);
            }

            $graded = $this->grade($attempt->id, $item, $answer);
            $stamp = LearnerClock::stamp($now);

            DB::table('assessment_answers')->insert([
                'id' => strtolower((string) Str::ulid()),
                'assessment_attempt_id' => $attempt->id,
                'assessment_id' => $assessment->id,
                'student_user_id' => $student->id,
                'assessment_item_id' => $item->id,
                'content_check_question_id' => $item->content_check_question_id,
                'question_type' => $item->question_type->value,
                'question_lineage_id' => $item->question_lineage_id,
                'option_id' => $graded->optionId,
                'number_value' => $graded->numberValue,
                'arrangement' => $graded->arrangement,
                'is_correct' => $graded->correct,
                'request_key' => $requestKey,
                'answered_on' => $date,
                'occurred_at' => $stamp,
            ]);

            DB::table('assessment_attempts')->where('id', $attempt->id)->update(['last_activity_at' => $stamp, 'updated_at' => $stamp]);

            return $result($item->id, false);
        }, PermissionKey::InstituteAssessmentsTake);
    }

    /**
     * Grades the answer after checking that it uses the field the item's
     * type needs.
     *
     * @param  array<string, mixed>  $answer
     */
    private function grade(string $attemptId, AssessmentItem $item, array $answer): Graded
    {
        $type = $item->question_type->value;
        $field = match ($type) {
            'choice', 'blank' => 'option_key',
            'number' => 'number',
            default => 'arrangement',
        };
        $errors = [];

        foreach (self::FIELDS as $other) {
            if ($other !== $field && array_key_exists($other, $answer)) {
                $errors[$other] = [(string) __('validation.prohibited', ['attribute' => __('assessment.fields.'.$other)])];
            }
        }

        if (! array_key_exists($field, $answer)) {
            $errors[$field] = [(string) __('validation.required', ['attribute' => __('assessment.fields.'.$field)])];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $row = QuestionBank::load([$item->content_check_question_id])[$item->content_check_question_id] ?? null;

        try {
            return GameGrader::grade($type, AttemptQuestions::graderQuestion($row ?? ['options' => [], 'number_answer' => null, 'items' => []]), $answer, AttemptQuestions::seed($attemptId, $item->id));
        } catch (InvalidArgumentException $exception) {
            $reason = in_array($exception->getMessage(), ['option_not_in_question', 'number_format', 'arrangement_invalid'], true) ? $exception->getMessage() : 'number_format';

            throw ValidationException::withMessages([$field => [(string) __('learning.validation.'.$reason)]]);
        }
    }

    /**
     * Whether an answer is the same as a stored one once normalised (the
     * option behind the key, the integer after Bengali digits, the item
     * positions behind the keys).
     *
     * @param  array<string, mixed>  $answer
     */
    private function identical(string $attemptId, AssessmentItem $item, object $stored, array $answer): bool
    {
        try {
            $graded = $this->grade($attemptId, $item, $answer);
        } catch (ValidationException) {
            return false;
        }

        return $graded->optionId === ($stored->option_id === null ? null : (string) $stored->option_id)
            && $graded->numberValue === ($stored->number_value === null ? null : (int) $stored->number_value)
            && $graded->arrangement === ($stored->arrangement === null ? null : (string) $stored->arrangement);
    }
}

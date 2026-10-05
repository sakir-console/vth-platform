<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\GameGrader;
use App\Modules\Learning\Support\Graded;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\MisconceptionObservations;
use App\Modules\Learning\Support\RewardLedger;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunGuard;
use App\Modules\Learning\Support\RunTransitions;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * L9: one answer to a drawn question (spec §6.5, §6.13, D-154, D-155).
 * After W0 and the run in scope (locked, with its walk):
 *
 * 1. key replay: the same question and the same normalised answer → the
 *    stored result; anything else → 422 learning.key_reused;
 * 2. usability (a stale walk is ended and committed before the refusal);
 * 3. already answered (any round): an identical answer is a replay, a
 *    different one 409 learning_run.question_answered;
 * 4. the run must be checking (409 invalid_step) and the question in its
 *    current round (422);
 * 5. grading by shown keys (GameGrader): only the answer field the type
 *    needs is accepted (422 prohibited / required / the field's reason);
 * 6. evidence eligibility (D-155), from plain reads of the student's own
 *    rows, exact under the profile lock;
 * 7. the append-only response, the run touched;
 *    7b. (Phase 5) for an evidence answer, its misconception observations
 *    (MisconceptionObservations, spec §5.3);
 * 8. the round closed when every question is answered (ApplyRoundOutcome);
 * 9. the rewards, last (RewardLedger).
 */
final class AnswerQuestion
{
    private const FIELDS = ['option_key', 'number', 'arrangement'];

    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly RunGuard $guard,
        private readonly ApplyRoundOutcome $outcome,
        private readonly RewardLedger $ledger,
    ) {}

    /**
     * @param  array{option_key?: int, number?: int|string, arrangement?: list<int>}  $answer
     * @return array{run: LearningRun, response_id: string, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $runId, string $runQuestionId, array $answer, string $requestKey, string $locale): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $instituteId, $runId, $runQuestionId, $answer, $requestKey, $locale): mixed {
            $run = $this->guard->lock($student->id, $instituteId, $current, $runId);
            $result = fn (string $responseId, bool $replayed): array => [
                'run' => LearningRun::query()->findOrFail($run->id), 'response_id' => $responseId, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current,
            ];
            $content = RunContent::load($run, $locale);

            $stored = DB::table('learning_responses')->where('learning_run_id', $run->id)->where('request_key', $requestKey)->first();

            if ($stored !== null) {
                if ((string) $stored->learning_run_question_id !== $runQuestionId || ! $this->identical($stored, $answer, $content)) {
                    throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
                }

                return $result((string) $stored->id, true);
            }

            $refusal = $this->guard->usability($run, $current, $now);

            if ($refusal !== null) {
                return $refusal;
            }

            $answered = DB::table('learning_responses')->where('learning_run_id', $run->id)->where('learning_run_question_id', $runQuestionId)->first();

            if ($answered !== null) {
                if (! $this->identical($answered, $answer, $content)) {
                    throw new RefusedRequest(ApiErrorCode::LearningRunQuestionAnswered, 409, ['run_question_id' => $runQuestionId]);
                }

                return $result((string) $answered->id, true);
            }

            if ($run->status->value !== 'checking') {
                throw RunGuard::invalidStep($run);
            }

            $drawn = DB::table('learning_run_questions')->where('id', $runQuestionId)->where('learning_run_id', $run->id)
                ->where('round_number', $run->round_number)->first();

            if ($drawn === null) {
                throw ValidationException::withMessages(['run_question_id' => [(string) __('learning.validation.question_not_in_round')]]);
            }

            $graded = $this->grade($drawn, $answer, $content);
            $date = RunTransitions::date($now);
            $evidence = $this->isEvidence($run, $drawn, $date);
            $responseId = strtolower((string) Str::ulid());

            DB::table('learning_responses')->insert([
                'id' => $responseId,
                'learning_run_question_id' => $drawn->id,
                'learning_run_id' => $run->id,
                'student_user_id' => $run->student_user_id,
                'round_number' => $drawn->round_number,
                'content_check_question_id' => $drawn->content_check_question_id,
                'question_type' => $drawn->question_type,
                'question_lineage_id' => $drawn->question_lineage_id,
                'learning_concept_id' => $drawn->learning_concept_id,
                'option_id' => $graded->optionId,
                'number_value' => $graded->numberValue,
                'arrangement' => $graded->arrangement,
                'is_correct' => $graded->correct,
                'is_evidence' => $evidence,
                'request_key' => $requestKey,
                'answered_on' => $date,
                'occurred_at' => LearnerClock::stamp($now),
            ]);

            if ($evidence) {
                MisconceptionObservations::record($run, $drawn, $graded, $responseId, $date, $now);
            }

            RunTransitions::touch($run->id, $now);

            $unanswered = DB::table('learning_run_questions as q')
                ->leftJoin('learning_responses as r', 'r.learning_run_question_id', '=', 'q.id')
                ->where('q.learning_run_id', $run->id)
                ->where('q.round_number', $run->round_number)
                ->whereNull('r.id')
                ->exists();
            $newEvidence = $unanswered ? [] : $this->outcome->handle(LearningRun::query()->findOrFail($run->id), $content, $now);

            $response = DB::table('learning_responses')->where('id', $responseId)->first();
            $this->ledger->afterAnswer(LearningRun::query()->findOrFail($run->id), $response, $newEvidence, $now);

            return $result($responseId, false);
        });
    }

    /**
     * Grades the answer after checking that it uses the field its type needs.
     *
     * @param  array<string, mixed>  $answer
     */
    private function grade(object $drawn, array $answer, RunContent $content): Graded
    {
        $type = (string) $drawn->question_type;
        $field = match ($type) {
            'choice', 'blank' => 'option_key',
            'number' => 'number',
            default => 'arrangement',
        };
        $errors = [];

        foreach (self::FIELDS as $other) {
            if ($other !== $field && array_key_exists($other, $answer)) {
                $errors[$other] = [(string) __('validation.prohibited', ['attribute' => __('learning.fields.'.$other)])];
            }
        }

        if (! array_key_exists($field, $answer)) {
            $errors[$field] = [(string) __('validation.required', ['attribute' => __('learning.fields.'.$field)])];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            return GameGrader::grade($type, RunContent::graderQuestion($content->question((string) $drawn->content_check_question_id) ?? []), $answer, (string) $drawn->id);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$field => [(string) __('learning.validation.'.self::reason($exception->getMessage()))]]);
        }
    }

    /**
     * Whether an answer is the same as a stored one once normalised (the
     * option behind the key, the integer after Bengali digits, the item
     * positions behind the keys).
     *
     * @param  array<string, mixed>  $answer
     */
    private function identical(object $stored, array $answer, RunContent $content): bool
    {
        $drawn = DB::table('learning_run_questions')->where('id', $stored->learning_run_question_id)->first();

        if ($drawn === null) {
            return false;
        }

        try {
            $graded = $this->grade($drawn, $answer, $content);
        } catch (ValidationException) {
            return false;
        }

        return $graded->optionId === $stored->option_id
            && $graded->numberValue === ($stored->number_value === null ? null : (int) $stored->number_value)
            && $graded->arrangement === $stored->arrangement;
    }

    /**
     * D-155: the first answer of the lineage today, the first in this run,
     * and not answered in another run or revealed by another completed
     * lesson, review or (Phase 5, D-206) practice run since this question
     * was drawn.
     */
    private function isEvidence(LearningRun $run, object $drawn, string $date): bool
    {
        $studentId = $run->student_user_id;
        $lineage = (string) $drawn->question_lineage_id;

        $today = DB::table('learning_responses')->where('student_user_id', $studentId)->where('question_lineage_id', $lineage)->where('answered_on', $date)->exists();
        $inRun = DB::table('learning_responses')->where('learning_run_id', $run->id)->where('question_lineage_id', $lineage)->exists();
        $elsewhere = DB::table('learning_responses')->where('student_user_id', $studentId)->where('question_lineage_id', $lineage)
            ->where('learning_run_id', '<>', $run->id)->where('occurred_at', '>', $drawn->created_at)->exists();
        $revealed = DB::table('learning_run_questions as q')
            ->join('learning_runs as r', 'r.id', '=', 'q.learning_run_id')
            ->where('q.student_user_id', $studentId)
            ->where('q.question_lineage_id', $lineage)
            ->where('r.id', '<>', $run->id)
            ->where('r.status', 'completed')
            ->whereIn('r.kind', ['lesson', 'review', 'practice'])
            ->where('r.ended_at', '>', $drawn->created_at)
            ->exists();

        return ! $today && ! $inRun && ! $elsewhere && ! $revealed;
    }

    private static function reason(string $reason): string
    {
        return in_array($reason, ['option_not_in_question', 'number_format', 'arrangement_invalid'], true) ? $reason : 'number_format';
    }
}

<?php

namespace App\Modules\Learning\Support;

use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the misconception observations of one evidence answer (spec §5.3,
 * D-204), called by AnswerQuestion right after the response insert and
 * only when the response is evidence:
 *
 * 1. the question's wrong-answer links (T10), a plain read (published rows
 *    are immutable); none → nothing;
 * 2. a wrong answer: one `hit` row per link whose option (choice, blank) or
 *    number (number) is the given answer;
 * 3. a right answer: one `clean` row per distinct misconception linked on
 *    the question, naming its lowest-id link;
 * 4. a wrong answer that matches no link writes nothing.
 *
 * Every row carries its run's institute, class subject and subject and the
 * transaction's date and instant. Nothing else writes the table: not
 * assessments, paper marks, staff, confusion taps or non-evidence answers.
 */
final class MisconceptionObservations
{
    public static function record(LearningRun $run, object $drawn, Graded $graded, string $responseId, string $date, CarbonImmutable $now): void
    {
        $links = DB::table('content_check_misconception_links')
            ->where('content_check_question_id', $drawn->content_check_question_id)
            ->orderBy('id')
            ->get(['id', 'content_check_option_id', 'number_value', 'learning_misconception_id']);

        if ($links->isEmpty()) {
            return;
        }

        $rows = [];

        if ($graded->correct) {
            foreach ($links as $link) {
                $rows[(string) $link->learning_misconception_id] ??= ['outcome' => 'clean', 'link' => (string) $link->id];
            }
        } else {
            foreach ($links as $link) {
                $matches = $link->content_check_option_id !== null
                    ? $graded->optionId !== null && (string) $link->content_check_option_id === $graded->optionId
                    : $graded->numberValue !== null && $link->number_value !== null && (int) $link->number_value === $graded->numberValue;

                if ($matches) {
                    $rows[(string) $link->learning_misconception_id] ??= ['outcome' => 'hit', 'link' => (string) $link->id];
                }
            }
        }

        if ($rows === []) {
            return;
        }

        $stamp = LearnerClock::stamp($now);
        $inserts = [];

        foreach ($rows as $misconceptionId => $row) {
            $inserts[] = [
                'id' => strtolower((string) Str::ulid()),
                'student_user_id' => $run->student_user_id,
                'institute_id' => $run->institute_id,
                'class_subject_id' => $run->class_subject_id,
                'subject_id' => $run->subject_id,
                'learning_misconception_id' => $misconceptionId,
                'outcome' => $row['outcome'],
                'learning_run_id' => $run->id,
                'content_version_id' => $run->content_version_id,
                'learning_response_id' => $responseId,
                'response_correct' => $graded->correct,
                'response_evidence' => true,
                'content_check_question_id' => (string) $drawn->content_check_question_id,
                'question_type' => (string) $drawn->question_type,
                'question_lineage_id' => (string) $drawn->question_lineage_id,
                'content_check_misconception_link_id' => $row['link'],
                'local_date' => $date,
                'occurred_at' => $stamp,
            ];
        }

        DB::table('learning_misconception_observations')->insert($inserts);
    }
}

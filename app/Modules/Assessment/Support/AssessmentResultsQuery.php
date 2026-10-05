<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Enums\ChildResultStatus;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The results of a class check (T12, spec §5.6 Results, D-213, D-226,
 * D-227), computed on read for the section's children **now** (a child who
 * moved away disappears). Attempts and sheets are matched to roster
 * children by (assessment, the child's user id), never by the enrolment id
 * they were written with, so a child who moved away and back keeps them.
 *
 * - children, in roll order: the in-app status (`not_started`,
 *   `in_progress` while the check is open, `submitted`,
 *   `ended_unsubmitted` once it ended or was closed) or the paper status
 *   (`not_entered`, `entered`, `absent`), and a ResultCount for an attempt
 *   or an entered sheet over the non-voided items (`answered` never counts
 *   a paper "no answer");
 * - participation: the children per status (every status of the other
 *   delivery is 0);
 * - items, in position order: answered, correct, paper "no answer", the
 *   children per authored letter (in-app answers mapped by option id) with
 *   the letter's correctness and misconception, and the wrong numbers
 *   (at most 5, by count then value) with theirs; a voided item has zero
 *   counts;
 * - misconceptions: per misconception linked on an item and named in the
 *   class subject's current catalogue, the roster children whose answer or
 *   mark hit one of its links (roll order), most children first, then
 *   catalogue position.
 *
 * No average, percentage, share or ordering of children. A fixed number of
 * plain queries.
 */
final class AssessmentResultsQuery
{
    /**
     * Every roster child's status for each check (two queries: attempts and
     * sheets).
     *
     * @param  iterable<Assessment>  $assessments
     * @param  list<string>  $studentIds
     * @return array<string, array<string, string>> assessment id => student user id => ChildResultStatus value
     */
    public static function statuses(iterable $assessments, array $studentIds, string $today): array
    {
        $assessments = collect($assessments);
        $ids = $assessments->pluck('id')->all();
        $attempts = [];
        $sheets = [];

        if ($ids !== [] && $studentIds !== []) {
            foreach (DB::table('assessment_attempts')->whereIn('assessment_id', $ids)->whereIn('student_user_id', $studentIds)->get(['assessment_id', 'student_user_id', 'status']) as $row) {
                $attempts[$row->assessment_id][$row->student_user_id] = (string) $row->status;
            }

            foreach (DB::table('assessment_paper_sheets')->whereIn('assessment_id', $ids)->whereIn('student_user_id', $studentIds)->get(['assessment_id', 'student_user_id', 'status']) as $row) {
                $sheets[$row->assessment_id][$row->student_user_id] = (string) $row->status;
            }
        }

        $statuses = [];

        foreach ($assessments as $assessment) {
            $phase = AssessmentPhase::of($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), $today)->value;

            foreach ($studentIds as $studentId) {
                $statuses[$assessment->id][$studentId] = $assessment->delivery->value === 'paper'
                    ? ($sheets[$assessment->id][$studentId] ?? ChildResultStatus::NotEntered->value)
                    : self::attemptStatus($attempts[$assessment->id][$studentId] ?? null, $phase);
            }
        }

        return $statuses;
    }

    /**
     * The in-app status of a child's attempt (or none) in a phase.
     */
    public static function attemptStatus(?string $attemptStatus, string $phase): string
    {
        return match (true) {
            $attemptStatus === null => ChildResultStatus::NotStarted->value,
            $attemptStatus === 'submitted' => ChildResultStatus::Submitted->value,
            $phase === 'open' || $phase === 'upcoming' => ChildResultStatus::InProgress->value,
            default => ChildResultStatus::EndedUnsubmitted->value,
        };
    }

    /**
     * Counts of children per status: every status is a key.
     *
     * @param  iterable<string>  $statuses
     * @return array<string, int>
     */
    public static function participation(iterable $statuses): array
    {
        $counts = array_fill_keys(ChildResultStatus::values(), 0);

        foreach ($statuses as $status) {
            $counts[$status]++;
        }

        return $counts;
    }

    /**
     * The whole results of one check for the roster.
     *
     * @param  Collection<int, StudentEnrollment>  $roster  roll order
     * @return array{roster_count: int, participation: array<string, int>, items: list<array<string, mixed>>, misconceptions: list<array{misconception: array<string, mixed>, enrollment_ids: list<string>}>, children: list<array{enrollment: StudentEnrollment, status: string, result: array{correct: int, answered: int, total: int}|null}>}
     */
    public function forAssessment(Assessment $assessment, Collection $roster, VersionConcepts $current, ?VersionConcepts $pinned, string $today, string $locale): array
    {
        $items = $assessment->items()->get();
        $rows = QuestionBank::load($items->pluck('content_check_question_id')->all());
        $voided = AttemptQuestions::voided($items);
        $studentIds = $roster->pluck('student_user_id')->map(fn (mixed $id): string => (string) $id)->all();
        $paper = $assessment->delivery->value === 'paper';
        $phase = AssessmentPhase::of($assessment->status->value, $assessment->opens_on?->toDateString(), $assessment->closes_on?->toDateString(), $today)->value;

        /** @var array<string, array{status: string, answers: array<string, object>}> $byStudent */
        $byStudent = [];

        if ($studentIds !== []) {
            if ($paper) {
                $sheets = DB::table('assessment_paper_sheets')->where('assessment_id', $assessment->id)->whereIn('student_user_id', $studentIds)->get(['id', 'student_user_id', 'status']);
                $marks = $sheets->isEmpty() ? collect() : DB::table('assessment_paper_marks')->whereIn('assessment_paper_sheet_id', $sheets->pluck('id')->all())
                    ->get(['assessment_paper_sheet_id', 'assessment_item_id', 'option_id', 'number_value', 'no_answer', 'is_correct'])
                    ->groupBy('assessment_paper_sheet_id');

                foreach ($sheets as $sheet) {
                    $byStudent[(string) $sheet->student_user_id] = [
                        'status' => (string) $sheet->status,
                        'answers' => collect($marks->get($sheet->id, []))->keyBy('assessment_item_id')->all(),
                    ];
                }
            } else {
                $attempts = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->whereIn('student_user_id', $studentIds)->get(['id', 'student_user_id', 'status']);
                $answers = DB::table('assessment_answers')->where('assessment_id', $assessment->id)->whereIn('student_user_id', $studentIds)
                    ->get(['student_user_id', 'assessment_item_id', 'option_id', 'number_value', 'is_correct'])
                    ->groupBy('student_user_id');

                foreach ($attempts as $attempt) {
                    $byStudent[(string) $attempt->student_user_id] = [
                        'status' => self::attemptStatus((string) $attempt->status, $phase),
                        'answers' => collect($answers->get($attempt->student_user_id, []))->keyBy('assessment_item_id')->all(),
                    ];
                }
            }
        }

        $children = [];

        foreach ($roster as $enrollment) {
            $entry = $byStudent[(string) $enrollment->student_user_id] ?? null;
            $status = $entry['status'] ?? ($paper ? ChildResultStatus::NotEntered->value : ChildResultStatus::NotStarted->value);
            $scored = $entry !== null && ($paper ? $status === 'entered' : true);
            $children[] = [
                'enrollment' => $enrollment,
                'status' => $status,
                'result' => $scored ? self::count($items, $voided, $entry['answers']) : null,
            ];
        }

        $statItems = [];
        $hits = [];

        foreach ($items as $item) {
            $statItems[] = $this->item($item, $rows[$item->content_check_question_id] ?? null, (bool) ($voided[$item->id] ?? false), $byStudent, $roster, $current, $pinned, $locale, $hits);
        }

        return [
            'roster_count' => $roster->count(),
            'participation' => self::participation(array_column($children, 'status')),
            'items' => $statItems,
            'misconceptions' => self::misconceptions($hits, $roster, $current, $locale),
            'children' => $children,
        ];
    }

    /**
     * A ResultCount over the non-voided items of one child's answers or
     * marks: `answered` counts a stored answer, or a letter or number mark
     * (never a "no answer" mark).
     *
     * @param  iterable<AssessmentItem>  $items
     * @param  array<string, bool>  $voided
     * @param  array<string, object>  $answers  by item id
     * @return array{correct: int, answered: int, total: int}
     */
    public static function count(iterable $items, array $voided, array $answers): array
    {
        $total = 0;
        $answered = 0;
        $correct = 0;

        foreach ($items as $item) {
            if ($voided[$item->id] ?? false) {
                continue;
            }

            $total++;
            $answer = $answers[$item->id] ?? null;

            if ($answer !== null && ! (bool) ($answer->no_answer ?? false)) {
                $answered++;
                $correct += (bool) $answer->is_correct ? 1 : 0;
            }
        }

        return ['correct' => $correct, 'answered' => $answered, 'total' => $total];
    }

    /**
     * @param  array<string, mixed>|null  $row
     * @param  array<string, array{status: string, answers: array<string, object>}>  $byStudent
     * @param  Collection<int, StudentEnrollment>  $roster
     * @param  array<string, array<string, true>>  $hits  misconception id => enrollment id => true (filled)
     * @return array<string, mixed>
     */
    private function item(AssessmentItem $item, ?array $row, bool $voided, array $byStudent, Collection $roster, VersionConcepts $current, ?VersionConcepts $pinned, string $locale, array &$hits): array
    {
        $type = $item->question_type->value;
        $lang = $row === null ? 'bn' : QuestionBank::lang($row, $locale);
        $answered = 0;
        $correct = 0;
        $noAnswer = 0;
        $chosen = [];
        $wrong = [];
        $optionLinks = [];
        $numberLinks = [];

        foreach ($row['options'] ?? [] as $option) {
            if ($option['learning_misconception_id'] !== null) {
                $optionLinks[$option['id']] = (string) $option['learning_misconception_id'];
            }
        }

        foreach ($row['wrong_numbers'] ?? [] as $link) {
            $numberLinks[(int) $link['value']] = (string) $link['learning_misconception_id'];
        }

        if (! $voided) {
            foreach ($roster as $enrollment) {
                $answer = $byStudent[(string) $enrollment->student_user_id]['answers'][$item->id] ?? null;

                if ($answer === null) {
                    continue;
                }

                if ((bool) ($answer->no_answer ?? false)) {
                    $noAnswer++;

                    continue;
                }

                $answered++;
                $correct += (bool) $answer->is_correct ? 1 : 0;
                $misconception = null;

                if ($answer->option_id !== null) {
                    $chosen[(string) $answer->option_id] = ($chosen[(string) $answer->option_id] ?? 0) + 1;
                    $misconception = $optionLinks[(string) $answer->option_id] ?? null;
                } elseif ($answer->number_value !== null && ! (bool) $answer->is_correct) {
                    $value = (int) $answer->number_value;
                    $wrong[$value] = ($wrong[$value] ?? 0) + 1;
                    $misconception = $numberLinks[$value] ?? null;
                }

                if ($misconception !== null && $current->hasMisconception($misconception)) {
                    $hits[$misconception][$enrollment->id] = true;
                }
            }
        }

        $letters = [];

        if (in_array($type, ['choice', 'blank'], true)) {
            foreach ($row['options'] ?? [] as $option) {
                $letters[] = [
                    'letter' => PaperAnswer::letterOf((int) $option['position']) ?? 'D',
                    'is_correct' => (bool) $option['is_correct'],
                    'chosen' => $chosen[$option['id']] ?? 0,
                    'misconception' => isset($optionLinks[$option['id']]) ? $current->staffMisconception($optionLinks[$option['id']], $locale) : null,
                ];
            }
        }

        $wrongNumbers = [];

        foreach ($wrong as $value => $count) {
            $wrongNumbers[] = ['value' => (int) $value, 'count' => $count];
        }

        usort($wrongNumbers, fn (array $a, array $b): int => [-$a['count'], $a['value']] <=> [-$b['count'], $b['value']]);
        $wrongNumbers = array_map(fn (array $entry): array => [
            ...$entry,
            'misconception' => isset($numberLinks[$entry['value']]) ? $current->staffMisconception($numberLinks[$entry['value']], $locale) : null,
        ], array_slice($wrongNumbers, 0, 5));

        return [
            'item_id' => $item->id,
            'position' => $item->position,
            'voided' => $voided,
            'type' => $type,
            'prompt' => $row === null ? '' : (QuestionBank::text($row, $lang, 'prompt') ?? ''),
            'lang' => $lang,
            'concept' => $current->name($item->learning_concept_id, $locale) ?? $pinned?->name($item->learning_concept_id, $locale) ?? ['name' => '', 'lang' => 'bn'],
            'answered' => $answered,
            'correct' => $correct,
            'no_answer' => $noAnswer,
            'letters' => $letters,
            'wrong_numbers' => $wrongNumbers,
        ];
    }

    /**
     * @param  array<string, array<string, true>>  $hits
     * @param  Collection<int, StudentEnrollment>  $roster
     * @return list<array{misconception: array<string, mixed>, enrollment_ids: list<string>}>
     */
    private static function misconceptions(array $hits, Collection $roster, VersionConcepts $current, string $locale): array
    {
        $entries = [];

        foreach ($hits as $misconceptionId => $children) {
            $ids = $roster->filter(fn (StudentEnrollment $enrollment): bool => isset($children[$enrollment->id]))->pluck('id')->values()->all();
            $entries[] = [
                'sort' => [-count($ids), $current->misconceptionPosition($misconceptionId), $misconceptionId],
                'misconception' => $current->staffMisconception($misconceptionId, $locale),
                'enrollment_ids' => $ids,
            ];
        }

        usort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $entry): array => ['misconception' => $entry['misconception'], 'enrollment_ids' => $entry['enrollment_ids']], $entries);
    }
}

<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentResultsQuery;
use App\Modules\Assessment\Support\AttemptQuestions;
use App\Modules\Assessment\Support\PaperAnswer;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Learning\Support\LearnerTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The paper mark entry of a paper check (spec §8.1 PaperSheetRoster and
 * PaperSheet, D-209): the section's children now in roll order with their
 * sheet status and version, and one child's sheet: the non-voided items in
 * position order with their options lettered A–D in authored order (no
 * correctness), the marks with their graded correctness (staff data), the
 * ResultCount of an entered sheet, the latest enterer's name, the save
 * instant and the next roster child after this one (roll order, wrapping)
 * without a sheet. Sheets are matched by (check, the child's user id).
 */
final class PaperSheetPresenter
{
    /**
     * @param  array<string, mixed>  $row  the TeacherAssessmentRow
     * @param  Collection<int, StudentEnrollment>  $roster  roll order
     * @return array<string, mixed>
     */
    public static function roster(array $row, Assessment $assessment, Collection $roster): array
    {
        $sheets = self::sheets($assessment, $roster);

        return [
            'assessment' => $row,
            'children' => $roster->map(fn (StudentEnrollment $enrollment): array => [
                'student' => TeachingScope::studentRef($enrollment),
                'status' => $sheets[$enrollment->student_user_id]->status ?? 'not_entered',
                'version' => isset($sheets[$enrollment->student_user_id]) ? (int) $sheets[$enrollment->student_user_id]->version : null,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row  the TeacherAssessmentRow
     * @param  Collection<int, StudentEnrollment>  $roster  roll order
     * @return array<string, mixed>
     */
    public static function sheet(array $row, Assessment $assessment, StudentEnrollment $enrollment, Collection $roster, string $locale): array
    {
        $sheets = self::sheets($assessment, $roster);
        $sheet = $sheets[$enrollment->student_user_id] ?? null;
        $items = $assessment->items()->get();
        $voided = AttemptQuestions::voided($items);
        $live = $items->filter(fn ($item): bool => ! ($voided[$item->id] ?? false))->values();
        $rows = QuestionBank::load($live->pluck('content_check_question_id')->all());
        $marks = $sheet === null || $sheet->status !== 'entered' ? collect() : DB::table('assessment_paper_marks')
            ->where('assessment_paper_sheet_id', $sheet->id)
            ->get(['assessment_item_id', 'option_id', 'number_value', 'no_answer', 'is_correct'])
            ->keyBy('assessment_item_id');
        $presentedItems = [];
        $presentedMarks = [];

        foreach ($live as $item) {
            $question = $rows[$item->content_check_question_id] ?? null;
            $lang = $question === null ? 'bn' : QuestionBank::lang($question, $locale);
            $letters = [];
            $options = [];

            foreach ($question['options'] ?? [] as $option) {
                $letter = PaperAnswer::letterOf((int) $option['position']);

                if ($letter !== null) {
                    $letters[$option['id']] = $letter;
                    $options[] = ['letter' => $letter, 'text' => QuestionBank::text($option, $lang, 'text') ?? ''];
                }
            }

            $presentedItems[] = [
                'item_id' => $item->id,
                'position' => $item->position,
                'type' => $item->question_type->value,
                'prompt' => $question === null ? '' : (QuestionBank::text($question, $lang, 'prompt') ?? ''),
                'lang' => $lang,
                'options' => $options,
            ];

            $mark = $marks->get($item->id);

            if ($mark !== null) {
                $presentedMarks[] = [
                    'item_id' => $item->id,
                    'option_letter' => $mark->option_id === null ? null : ($letters[(string) $mark->option_id] ?? null),
                    'number' => $mark->number_value === null ? null : (int) $mark->number_value,
                    'no_answer' => (bool) $mark->no_answer,
                    'correct' => (bool) $mark->is_correct,
                ];
            }
        }

        $enteredBy = $sheet === null ? null : ['display_name' => TeacherAssessmentPresenter::creators([(string) $sheet->entered_by_user_id])[(string) $sheet->entered_by_user_id] ?? null];

        return [
            'assessment' => $row,
            'student' => TeachingScope::studentRef($enrollment),
            'status' => $sheet->status ?? 'not_entered',
            'version' => $sheet === null ? null : (int) $sheet->version,
            'items' => $presentedItems,
            'marks' => $presentedMarks,
            'result' => $sheet !== null && $sheet->status === 'entered' ? AssessmentResultsQuery::count($items, $voided, $marks->all()) : null,
            'entered_by' => $enteredBy,
            'updated_at' => $sheet === null ? null : LearnerTime::iso($sheet->updated_at),
            'next_enrollment_id' => self::next($enrollment, $roster, $sheets),
        ];
    }

    /**
     * The sheets of the roster children, by user id.
     *
     * @param  Collection<int, StudentEnrollment>  $roster
     * @return array<string, object>
     */
    private static function sheets(Assessment $assessment, Collection $roster): array
    {
        $ids = $roster->pluck('student_user_id')->map(fn (mixed $id): string => (string) $id)->unique()->values()->all();

        return $ids === [] ? [] : DB::table('assessment_paper_sheets')->where('assessment_id', $assessment->id)->whereIn('student_user_id', $ids)
            ->get(['id', 'student_user_id', 'status', 'version', 'entered_by_user_id', 'updated_at'])
            ->keyBy('student_user_id')
            ->all();
    }

    /**
     * The next roster child after this one, in roll order and wrapping,
     * without a sheet; null when every other child has one.
     *
     * @param  Collection<int, StudentEnrollment>  $roster
     * @param  array<string, object>  $sheets
     */
    private static function next(StudentEnrollment $enrollment, Collection $roster, array $sheets): ?string
    {
        $list = $roster->values();
        $index = $list->search(fn (StudentEnrollment $candidate): bool => $candidate->id === $enrollment->id);
        $count = $list->count();

        if ($index === false || $count === 0) {
            return null;
        }

        for ($step = 1; $step < $count; $step++) {
            $candidate = $list[($index + $step) % $count];

            if (! isset($sheets[$candidate->student_user_id])) {
                return $candidate->id;
            }
        }

        return null;
    }
}

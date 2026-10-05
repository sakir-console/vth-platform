<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Assessment\Models\AssessmentPaperSheet;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\AttemptQuestions;
use App\Modules\Assessment\Support\PaperAnswer;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Support\LearnerClock;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * T15: one child's paper sheet saved whole (spec §5.6 Paper sheets, §6.4
 * T15, §6.6, D-209, D-210). In one teacher transaction:
 *
 * 1. the re-checks; the path enrolment S by primary key (active, else 404);
 *    the assignment S (404), whose section the enrolment must be in (404);
 * 2. the assessment FOR UPDATE, a `paper` check of the assignment's section
 *    and class subject (404, never 409, so an in-app check does not reveal
 *    the paper endpoints); status `published` (409
 *    assessment.invalid_transition) and today on or after `opens_on` (409
 *    assessment.not_open);
 * 3. the sheet by (assessment, child's user id), a plain read, then the
 *    found row FOR UPDATE by primary key (the latest committed version);
 *    `version` must be null for a new sheet and equal the locked row's
 *    otherwise (409 resource.conflict + version); a concurrent first save
 *    meets `assessment_paper_sheets_student_unique` (409 + the committed
 *    version, AssessmentIdempotency);
 * 4. the marks: every non-voided item exactly once, one answer each, a
 *    letter only on choice and blank items within the item's options, a
 *    number only on number items (Bengali digits accepted); graded by
 *    PaperAnswer on the server;
 * 5. the old marks deleted, the sheet updated (status, the latest enterer,
 *    the child's current enrolment, version + 1) or inserted (version 1),
 *    the marks inserted, the audit row with counts only.
 *
 * Paper marks never write learner state and no learner lock is taken
 * (D-210).
 */
final class SavePaperSheet
{
    public function __construct(
        private readonly AssessmentLocks $locks,
        private readonly AssessmentAudit $audit,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $marks
     * @return array{assessment: Assessment, enrollment: StudentEnrollment}
     */
    public function handle(User $actor, string $instituteId, string $assignmentId, string $assessmentId, string $enrollmentId, ?int $version, bool $absent, array $marks): array
    {
        $committedVersion = function () use ($assessmentId, $enrollmentId): ?int {
            $studentId = StudentEnrollment::query()->whereKey(strtolower($enrollmentId))->value('student_user_id');
            $stored = DB::table('assessment_paper_sheets')->where('assessment_id', strtolower($assessmentId))->where('student_user_id', $studentId)->value('version');

            return $stored === null ? null : (int) $stored;
        };

        return $this->locks->write(function () use ($actor, $instituteId, $assignmentId, $assessmentId, $enrollmentId, $version, $absent, $marks): array {
            $membership = $this->locks->recheck($actor, $instituteId);
            $enrollment = $this->locks->enrollment($enrollmentId);
            $assignment = $this->locks->assignment($membership, $assignmentId);

            if ($enrollment->class_section_id !== $assignment->class_section_id) {
                throw new NotFoundHttpException;
            }

            $assessment = $this->locks->assessment($assignment, $assessmentId, paperOnly: true);
            AssessmentLocks::status($assessment, 'published');
            AssessmentLocks::opened($assessment, LearnerClock::today());

            $found = DB::table('assessment_paper_sheets')->where('assessment_id', $assessment->id)->where('student_user_id', $enrollment->student_user_id)->value('id');
            $sheet = $found === null ? null : AssessmentPaperSheet::query()->whereKey($found)->lockForUpdate()->first();

            if (($sheet === null && $version !== null) || ($sheet !== null && $sheet->version !== $version)) {
                throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $sheet?->version]);
            }

            $graded = $absent ? [] : $this->grade($assessment, $marks);
            $fromVersion = $sheet === null ? 0 : $sheet->version;

            if ($sheet !== null) {
                DB::table('assessment_paper_marks')->where('assessment_paper_sheet_id', $sheet->id)->delete();
            } else {
                $sheet = new AssessmentPaperSheet;
                $sheet->forceFill([
                    'assessment_id' => $assessment->id,
                    'delivery' => 'paper',
                    'institute_id' => $assessment->institute_id,
                    'class_section_id' => $assessment->class_section_id,
                    'class_subject_id' => $assessment->class_subject_id,
                    'subject_id' => $assessment->subject_id,
                    'student_user_id' => $enrollment->student_user_id,
                    'version' => 0,
                ]);
            }

            $sheet->forceFill([
                'student_enrollment_id' => $enrollment->id,
                'status' => $absent ? 'absent' : 'entered',
                'entered_by_membership_id' => $membership->id,
                'entered_by_user_id' => $actor->id,
                'version' => $sheet->version + 1,
            ])->save();

            $now = now();
            $rows = [];

            foreach ($graded as $mark) {
                $rows[] = [
                    'id' => strtolower((string) Str::ulid()),
                    'assessment_paper_sheet_id' => $sheet->id,
                    'sheet_status' => 'entered',
                    'assessment_id' => $assessment->id,
                    'assessment_item_id' => $mark['item']->id,
                    'content_check_question_id' => $mark['item']->content_check_question_id,
                    'question_type' => $mark['item']->question_type->value,
                    'question_lineage_id' => $mark['item']->question_lineage_id,
                    'option_id' => $mark['option_id'],
                    'number_value' => $mark['number_value'],
                    'no_answer' => $mark['no_answer'],
                    'is_correct' => $mark['is_correct'],
                    'created_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('assessment_paper_marks')->insert($rows);
            }

            $this->audit->sheetSaved($actor, $assessment, $assignment->id, $enrollment, $absent ? 'absent' : 'entered', count($rows), $fromVersion, $sheet->version);

            return ['assessment' => $assessment, 'enrollment' => $enrollment];
        }, $committedVersion);
    }

    /**
     * Validates and grades the marks against the check's items.
     *
     * @param  list<array<string, mixed>>  $marks
     * @return list<array{item: AssessmentItem, option_id: string|null, number_value: int|null, no_answer: bool, is_correct: bool}>
     */
    private function grade(Assessment $assessment, array $marks): array
    {
        $items = $assessment->items()->get()->keyBy('id');
        $voided = AttemptQuestions::voided($items);
        $rows = QuestionBank::load($items->pluck('content_check_question_id')->all());
        $errors = [];
        $graded = [];
        $duplicate = false;

        foreach ($marks as $index => $mark) {
            $item = $items->get((string) ($mark['item_id'] ?? ''));

            if ($item === null) {
                $errors["marks.{$index}.item_id"] = [(string) __('assessment.validation.item_not_in_assessment')];

                continue;
            }

            if ($voided[$item->id] ?? false) {
                $errors["marks.{$index}.item_id"] = [(string) __('assessment.validation.item_voided')];

                continue;
            }

            $row = $rows[$item->content_check_question_id] ?? null;
            $facts = [
                'type' => $item->question_type->value,
                'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'position' => $option['position'], 'is_correct' => $option['is_correct']], $row['options'] ?? []),
                'number_answer' => $row['number_answer'] ?? null,
            ];
            $answer = [
                'option_letter' => $mark['option_letter'] ?? null,
                'number' => $mark['number'] ?? null,
                'no_answer' => ($mark['no_answer'] ?? null) === true ? true : null,
            ];
            $refusal = PaperAnswer::refusal($facts, $answer);

            if ($refusal !== null) {
                [$path, $message] = match ($refusal) {
                    'one_answer' => ["marks.{$index}", 'mark_one_answer'],
                    'letter' => ["marks.{$index}.option_letter", 'letter_not_in_question'],
                    'type' => [$answer['option_letter'] !== null ? "marks.{$index}.option_letter" : "marks.{$index}.number", 'mark_type'],
                    default => ["marks.{$index}.number", 'number_format'],
                };
                $errors[$path] = [(string) __('assessment.validation.'.$message)];

                continue;
            }

            if (isset($graded[$item->id])) {
                $duplicate = true;

                continue;
            }

            $graded[$item->id] = ['item' => $item, ...(array) PaperAnswer::grade($facts, $answer)];
        }

        $expected = $items->filter(fn ($item): bool => ! ($voided[$item->id] ?? false))->keys()->sort()->values()->all();
        $given = array_keys($graded);
        sort($given);

        if ($errors === [] && ($duplicate || $given !== $expected)) {
            $errors['marks'] = [(string) __('assessment.validation.marks_incomplete')];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_values($graded);
    }
}

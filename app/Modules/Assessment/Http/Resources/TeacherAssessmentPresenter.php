<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Assessment\Support\AssessmentProblems;
use App\Modules\Assessment\Support\AssessmentResultsQuery;
use App\Modules\Assessment\Support\AttemptQuestions;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Support\Facades\DB;

/**
 * The teacher's class checks (spec §8.1 TeacherAssessmentRow and
 * TeacherAssessment): the row with the phase computed on read and the
 * participation of the section's children now (counts only), and the
 * detail with the assignment, the pinned items as BankQuestions (answer
 * keys are staff data), whether each item is voided (its version
 * withdrawn) or outdated (drafts), the problems (drafts only) and the
 * allowed actions. Instants are ISO-8601; dates `Y-m-d`.
 */
final class TeacherAssessmentPresenter
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly QuestionBank $bank,
        private readonly AssessmentProblems $problems,
    ) {}

    /**
     * TeacherAssessmentRows of the assignment's checks (a fixed number of
     * queries: the roster, the attempts, the sheets and the creators).
     *
     * @param  iterable<Assessment>  $assessments
     * @return list<array<string, mixed>>
     */
    public function rows(InstructorAssignment $assignment, iterable $assessments): array
    {
        $assessments = collect($assessments)->values();
        $today = LearnerClock::today();
        $studentIds = TeachingScope::rosterQuery($assignment->class_section_id)->pluck('student_user_id')->map(fn (mixed $id): string => (string) $id)->all();
        $statuses = AssessmentResultsQuery::statuses($assessments, $studentIds, $today);
        $names = self::creators($assessments->pluck('created_by_user_id')->all());

        return $assessments->map(fn (Assessment $assessment): array => self::row(
            $assessment,
            AssessmentResultsQuery::participation($statuses[$assessment->id] ?? []),
            $names[$assessment->created_by_user_id] ?? null,
            $today,
        ))->all();
    }

    /**
     * @param  array<string, int>  $participation
     * @return array<string, mixed>
     */
    public static function row(Assessment $assessment, array $participation, ?string $createdBy, string $today): array
    {
        $opensOn = $assessment->opens_on?->toDateString();
        $closesOn = $assessment->closes_on?->toDateString();

        return [
            'id' => $assessment->id,
            'title' => $assessment->title,
            'delivery' => $assessment->delivery->value,
            'status' => $assessment->status->value,
            'phase' => AssessmentPhase::of($assessment->status->value, $opensOn, $closesOn, $today)->value,
            'opens_on' => $opensOn,
            'closes_on' => $closesOn,
            'item_count' => $assessment->item_count,
            'participation' => $participation,
            'created_by' => ['display_name' => $createdBy],
            'updated_at' => $assessment->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The TeacherAssessmentRow of one check.
     *
     * @return array<string, mixed>
     */
    public function one(InstructorAssignment $assignment, Assessment $assessment): array
    {
        return $this->rows($assignment, [$assessment])[0];
    }

    /**
     * The TeacherAssessment of one check.
     *
     * @return array<string, mixed>
     */
    public function detail(InstructorAssignment $assignment, Assessment $assessment, string $locale): array
    {
        $today = LearnerClock::today();
        $items = $assessment->items()->get();
        ['version' => $current, 'concepts' => $currentConcepts] = $this->scope->curriculum($assignment);
        $pinned = $this->scope->concepts($assessment->curriculum_version_id);
        $concepts = $currentConcepts ?? $pinned;
        $draft = $assessment->status->value === 'draft';
        $problems = $draft ? $this->problems->for($assessment, $items, $today, $current?->id) : [];
        $outdated = [];

        foreach ($problems as $problem) {
            if ($problem['code'] === 'question_outdated') {
                $outdated[(int) $problem['position']] = $problem['current_question_id'];
            }
        }

        $hasResponses = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)->exists()
            || DB::table('assessment_paper_sheets')->where('assessment_id', $assessment->id)->exists();

        return [
            ...$this->one($assignment, $assessment),
            'assignment' => TeachingScope::assignmentRef($assignment),
            'version' => $assessment->version,
            'curriculum_version_id' => $assessment->curriculum_version_id,
            'published_at' => $assessment->published_at?->toIso8601String(),
            'closed_at' => $assessment->closed_at?->toIso8601String(),
            'cancelled_at' => $assessment->cancelled_at?->toIso8601String(),
            'items' => $this->items($assessment, $items, $concepts, $pinned, $current?->id, $outdated, $locale),
            'problems' => $problems,
            'allowed_actions' => AssessmentPhase::allowedActions($assessment->status->value, $assessment->delivery->value, $assessment->opens_on?->toDateString(), $today, $hasResponses),
        ];
    }

    /**
     * @param  iterable<AssessmentItem>  $items
     * @param  array<int, string|null>  $outdated  position => current question id
     * @return list<array<string, mixed>>
     */
    private function items(Assessment $assessment, iterable $items, VersionConcepts $concepts, VersionConcepts $pinned, ?string $currentVersionId, array $outdated, string $locale): array
    {
        $items = collect($items);
        $rows = QuestionBank::load($items->pluck('content_check_question_id')->all());
        $voided = AttemptQuestions::voided($items);
        $placed = $currentVersionId === null ? [] : $this->bank->placedSets($assessment->curriculum_id, $currentVersionId);
        $topics = $this->bank->topics($concepts, array_values(array_filter(array_map(fn (array $set): ?string => $set['topic_id'], $placed))));
        $used = QuestionBank::usedInEndedChecks($assessment->institute_id, $items->pluck('question_lineage_id')->all());
        $presented = [];

        foreach ($items as $item) {
            $row = $rows[$item->content_check_question_id] ?? null;

            if ($row === null) {
                continue;
            }

            $topicId = $placed[$item->content_id]['topic_id'] ?? null;
            $row['topic'] = $topicId === null ? null : ($topics[$topicId] ?? null);
            $presented[] = [
                'id' => $item->id,
                'position' => $item->position,
                'voided' => (bool) ($voided[$item->id] ?? false),
                'outdated' => array_key_exists($item->position, $outdated),
                'current_question_id' => $outdated[$item->position] ?? null,
                'question' => BankQuestionPresenter::present($row, $concepts, $pinned, $used[$item->question_lineage_id] ?? 0, $locale),
            ];
        }

        return $presented;
    }

    /**
     * @param  list<string>  $userIds
     * @return array<string, string|null>
     */
    public static function creators(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds)));

        return $userIds === [] ? [] : DB::table('users')->whereIn('id', $userIds)->pluck('display_name', 'id')
            ->map(fn (mixed $name): ?string => $name === null ? null : (string) $name)
            ->all();
    }
}

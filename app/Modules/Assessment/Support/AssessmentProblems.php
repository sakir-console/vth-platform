<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Enums\AssessmentProblemCode;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentItem;
use Illuminate\Support\Facades\DB;

/**
 * Why a draft cannot be published yet (spec §5.6 Problems, D-226), listed
 * on every draft read and re-run under locks at publish:
 *
 * - `items_too_few`: fewer than `vth.assessment.items_min` items;
 * - `question_unavailable` (+ position): the item's version is withdrawn,
 *   or its content is no longer placed under the current version V;
 * - `question_outdated` (+ position, current_question_id): the content now
 *   has another placed version under V; the current question of the same
 *   lineage there, or null when the lineage is gone;
 * - `window_missing`, `opens_in_past`;
 * - `curriculum_changed`: the draft is pinned to another curriculum
 *   version than V (a save re-pins).
 *
 * A fixed number of queries: the placements under V, the item versions'
 * statuses (unless the publish passes the locked ones), and the current
 * questions of the outdated lineages.
 */
final class AssessmentProblems
{
    public function __construct(private readonly QuestionBank $bank) {}

    /**
     * @param  iterable<AssessmentItem>  $items
     * @param  array<string, string>|null  $statuses  version id => status, read under lock by the publish
     * @return list<array{code: string, position: int|null, current_question_id: string|null}>
     */
    public function for(Assessment $assessment, iterable $items, string $today, ?string $currentVersionId, ?array $statuses = null): array
    {
        $items = collect($items)->sortBy('position')->values();
        $problems = [];

        if ($items->count() < (int) config('vth.assessment.items_min')) {
            $problems[] = self::problem(AssessmentProblemCode::ItemsTooFew);
        }

        $placed = $currentVersionId === null ? [] : $this->bank->placedSets($assessment->curriculum_id, $currentVersionId);
        $statuses ??= $items->isEmpty() ? [] : DB::table('content_versions')
            ->whereIn('id', $items->pluck('content_version_id')->unique()->values()->all())
            ->pluck('status', 'id')
            ->map(fn (mixed $status): string => (string) $status)
            ->all();
        $outdated = [];

        foreach ($items as $item) {
            $status = $statuses[$item->content_version_id] ?? null;
            $placedVersion = $placed[$item->content_id]['content_version_id'] ?? null;

            if ($status === null || $status === 'withdrawn' || $placedVersion === null) {
                $problems[] = self::problem(AssessmentProblemCode::QuestionUnavailable, $item->position);

                continue;
            }

            if ($placedVersion !== $item->content_version_id || $status !== 'published') {
                $outdated[] = ['item' => $item, 'version' => $placedVersion === $item->content_version_id ? null : $placedVersion];
                $problems[] = ['code' => 'pending_outdated', 'position' => $item->position, 'current_question_id' => null];
            }
        }

        $current = [];
        $versions = array_values(array_unique(array_filter(array_column($outdated, 'version'))));

        if ($versions !== []) {
            foreach (DB::table('content_check_questions')
                ->whereIn('content_version_id', $versions)
                ->whereIn('lineage_id', array_map(fn (array $entry): string => $entry['item']->question_lineage_id, $outdated))
                ->get(['id', 'content_version_id', 'lineage_id']) as $row) {
                $current[$row->content_version_id.'|'.$row->lineage_id] = (string) $row->id;
            }
        }

        foreach ($outdated as $entry) {
            foreach ($problems as $index => $problem) {
                if ($problem['code'] === 'pending_outdated' && $problem['position'] === $entry['item']->position) {
                    $problems[$index] = [
                        'code' => AssessmentProblemCode::QuestionOutdated->value,
                        'position' => $entry['item']->position,
                        'current_question_id' => $entry['version'] === null ? null : ($current[$entry['version'].'|'.$entry['item']->question_lineage_id] ?? null),
                    ];
                }
            }
        }

        $opensOn = $assessment->opens_on?->toDateString();

        if ($opensOn === null) {
            $problems[] = self::problem(AssessmentProblemCode::WindowMissing);
        } elseif (strcmp($opensOn, $today) < 0) {
            $problems[] = self::problem(AssessmentProblemCode::OpensInPast);
        }

        if ($currentVersionId === null || $assessment->curriculum_version_id !== $currentVersionId) {
            $problems[] = self::problem(AssessmentProblemCode::CurriculumChanged);
        }

        return $problems;
    }

    /**
     * @return array{code: string, position: int|null, current_question_id: string|null}
     */
    private static function problem(AssessmentProblemCode $code, ?int $position = null, ?string $currentQuestionId = null): array
    {
        return ['code' => $code->value, 'position' => $position, 'current_question_id' => $currentQuestionId];
    }
}

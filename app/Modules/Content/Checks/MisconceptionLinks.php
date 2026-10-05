<?php

namespace App\Modules\Content\Checks;

use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Models\ContentVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The wrong-answer links (T10) and the practice target (T11) of a content
 * version (spec §5.2, D-202, D-203). Both reference the version's pin, its
 * concepts and its options, so a draft save detaches them first (step 1b:
 * before option writes, the concept rewrite and the re-pin) and attaches
 * them again after the questions and their concepts are written (steps 8c′
 * and 8c″), by registry id, against the re-pinned curriculum version: a
 * link whose misconception the new pin does not declare, or whose option
 * is no longer wrong, is dropped, as is a target that the pin does not
 * declare under a concept of the version (then `practice_target_missing`).
 * A new version copies them by question and option lineage. Published
 * rows are immutable.
 */
final class MisconceptionLinks
{
    private const CHUNK = 200;

    /**
     * Step 1b: reads the draft's links and target, then deletes them.
     *
     * @return array{links: list<array{question_id: string, option_id: string|null, number_value: int|null, learning_misconception_id: string}>, target: string|null}
     */
    public function detach(ContentVersion $version): array
    {
        $links = DB::table('content_check_misconception_links')->where('content_version_id', $version->id)->orderBy('id')->get()
            ->map(fn (object $row): array => [
                'question_id' => (string) $row->content_check_question_id,
                'option_id' => $row->content_check_option_id === null ? null : (string) $row->content_check_option_id,
                'number_value' => $row->number_value === null ? null : (int) $row->number_value,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
            ])
            ->values()
            ->all();
        $target = DB::table('content_practice_targets')->where('content_version_id', $version->id)->value('learning_misconception_id');

        if ($links !== []) {
            DB::table('content_check_misconception_links')->where('content_version_id', $version->id)->delete();
        }

        if ($target !== null) {
            DB::table('content_practice_targets')->where('content_version_id', $version->id)->delete();
        }

        return ['links' => $links, 'target' => $target === null ? null : (string) $target];
    }

    /**
     * The links a saved document declares, with option paths resolved to
     * the row ids CheckQuestionWriter::apply() answered.
     *
     * @param  list<array<string, mixed>>  $questions  CheckQuestionDocument entries
     * @param  array{questions: array<string, string>, options: array<string, string>}  $ids
     * @return list<array{question_id: string, option_id: string|null, number_value: int|null, learning_misconception_id: string}>
     */
    public static function fromDocument(array $questions, array $ids): array
    {
        $links = [];

        foreach ($questions as $question) {
            $questionId = $ids['questions'][$question['path']] ?? null;

            if ($questionId === null) {
                continue;
            }

            foreach ($question['options'] as $option) {
                if (($option['learning_misconception_id'] ?? null) !== null && isset($ids['options'][$option['path']])) {
                    $links[] = ['question_id' => $questionId, 'option_id' => $ids['options'][$option['path']], 'number_value' => null, 'learning_misconception_id' => $option['learning_misconception_id']];
                }
            }

            foreach ($question['wrong_numbers'] ?? [] as $wrong) {
                $links[] = ['question_id' => $questionId, 'option_id' => null, 'number_value' => $wrong['value'], 'learning_misconception_id' => $wrong['learning_misconception_id']];
            }
        }

        return $links;
    }

    /**
     * Step 8c′: inserts the links whose misconception the version's pin
     * declares, on wrong options of choice and blank questions and on
     * number questions of the version.
     *
     * @param  list<array{question_id: string, option_id: string|null, number_value: int|null, learning_misconception_id: string}>  $links
     */
    public function attach(ContentVersion $version, array $links, Carbon $now): void
    {
        if ($links === []) {
            return;
        }

        $declared = array_flip(self::catalogue($version->curriculum_version_id));
        $types = DB::table('content_check_questions')->where('content_version_id', $version->id)->pluck('type', 'id')->all();
        $optionIds = array_values(array_filter(array_column($links, 'option_id')));
        $options = $optionIds === [] ? [] : DB::table('content_check_options')->whereIn('id', $optionIds)->get(['id', 'content_check_question_id', 'is_correct'])->keyBy('id')->all();
        $rows = [];

        foreach ($links as $link) {
            $type = $types[$link['question_id']] ?? null;

            if ($type === null || ! isset($declared[$link['learning_misconception_id']])) {
                continue;
            }

            if ($link['option_id'] !== null) {
                $option = $options[$link['option_id']] ?? null;

                if (! in_array($type, ['choice', 'blank'], true) || $option === null || $option->content_check_question_id !== $link['question_id'] || (bool) $option->is_correct) {
                    continue;
                }
            } elseif ($type !== 'number' || $link['number_value'] === null) {
                continue;
            }

            $rows[] = [
                'id' => self::newId(),
                'content_version_id' => $version->id,
                'curriculum_version_id' => $version->curriculum_version_id,
                'content_check_question_id' => $link['question_id'],
                'question_type' => $type,
                'content_check_option_id' => $link['option_id'],
                'option_correct' => $link['option_id'] === null ? null : false,
                'number_value' => $link['option_id'] === null ? $link['number_value'] : null,
                'learning_misconception_id' => $link['learning_misconception_id'],
                'created_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('content_check_misconception_links')->insert($chunk);
        }
    }

    /**
     * Step 8c″: inserts the practice target when the version's pin declares
     * it under a concept the version declares; otherwise nothing (submit
     * then reports `practice_target_missing`). Answers whether it was kept.
     */
    public function attachTarget(ContentVersion $version, ?string $misconceptionId, Carbon $now): bool
    {
        if ($misconceptionId === null || $version->loadMissing('content')->content->kind !== ContentKind::Practice) {
            return false;
        }

        $concept = DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $version->curriculum_version_id)
            ->where('learning_misconception_id', $misconceptionId)
            ->value('learning_concept_id');

        if ($concept === null || ! DB::table('content_version_concepts')->where('content_version_id', $version->id)->where('learning_concept_id', $concept)->exists()) {
            return false;
        }

        DB::table('content_practice_targets')->insert([
            'content_version_id' => $version->id,
            'content_id' => $version->content_id,
            'content_kind' => ContentKind::Practice->value,
            'curriculum_version_id' => $version->curriculum_version_id,
            'learning_misconception_id' => $misconceptionId,
            'learning_concept_id' => (string) $concept,
            'created_at' => $now,
        ]);

        return true;
    }

    /**
     * Copies the links and the target of a version into a new draft (whose
     * questions and options were copied with the same lineages), keeping
     * only what the draft's pin declares.
     */
    public function copy(ContentVersion $from, ContentVersion $to, Carbon $now): void
    {
        $questions = DB::table('content_check_questions as old')
            ->join('content_check_questions as new', function ($join) use ($to): void {
                $join->on('new.lineage_id', '=', 'old.lineage_id')->where('new.content_version_id', '=', $to->id);
            })
            ->where('old.content_version_id', $from->id)
            ->pluck('new.id as new_id', 'old.id as old_id')
            ->all();
        $options = DB::table('content_check_options as old')
            ->join('content_check_questions as old_question', 'old_question.id', '=', 'old.content_check_question_id')
            ->join('content_check_questions as new_question', function ($join) use ($to): void {
                $join->on('new_question.lineage_id', '=', 'old_question.lineage_id')->where('new_question.content_version_id', '=', $to->id);
            })
            ->join('content_check_options as new', function ($join): void {
                $join->on('new.content_check_question_id', '=', 'new_question.id')->on('new.lineage_id', '=', 'old.lineage_id');
            })
            ->where('old_question.content_version_id', $from->id)
            ->pluck('new.id as new_id', 'old.id as old_id')
            ->all();

        $links = [];

        foreach (DB::table('content_check_misconception_links')->where('content_version_id', $from->id)->orderBy('id')->get() as $row) {
            $question = $questions[$row->content_check_question_id] ?? null;
            $option = $row->content_check_option_id === null ? null : ($options[$row->content_check_option_id] ?? null);

            if ($question === null || ($row->content_check_option_id !== null && $option === null)) {
                continue;
            }

            $links[] = [
                'question_id' => (string) $question,
                'option_id' => $option === null ? null : (string) $option,
                'number_value' => $row->number_value === null ? null : (int) $row->number_value,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
            ];
        }

        $this->attach($to, $links, $now);

        $target = DB::table('content_practice_targets')->where('content_version_id', $from->id)->value('learning_misconception_id');
        $this->attachTarget($to, $target === null ? null : (string) $target, $now);
    }

    /**
     * The misconceptions a curriculum version declares, in position order.
     *
     * @return list<string>
     */
    public static function catalogue(string $curriculumVersionId): array
    {
        return DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $curriculumVersionId)
            ->orderBy('position')
            ->pluck('learning_misconception_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
    }

    private static function newId(): string
    {
        return strtolower((string) Str::ulid());
    }
}

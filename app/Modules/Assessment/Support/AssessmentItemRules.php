<?php

namespace App\Modules\Assessment\Support;

use Normalizer;

/**
 * The draft save's validation against the database (spec §5.6 Draft save,
 * D-207, D-224), checked inside the writer after the version and status:
 *
 * - items(): each id a question of a `question_set` content placed under the
 *   current curriculum version V, in a `published` or `superseded` version,
 *   with a concept link (`question_unavailable` at `question_ids.N`); no
 *   lineage twice (`duplicate_lineage`); a `paper` check only choice, blank
 *   and number questions (`question_not_markable`);
 * - window(): both dates or neither (`window_pair` at `opens_on`),
 *   `closes_on ≥ opens_on` and at most `window_max_days` apart
 *   (`window_invalid` at `closes_on`);
 * - titleNamesChild(): the title guard. The title and every display name of
 *   the section's active children are NFC-normalised and lower-cased; the
 *   title is refused when it contains, as a whole word, a child's whole
 *   name or any whitespace-separated part of it that still has at least 3
 *   characters after trimming punctuation. A rule-based guard, not a
 *   guarantee; its message never repeats the name.
 */
final class AssessmentItemRules
{
    public function __construct(private readonly QuestionBank $bank) {}

    /**
     * Resolves the question ids to item rows in the given order, or the
     * errors by path.
     *
     * @param  list<string>  $questionIds
     * @return array{items: list<array<string, mixed>>, errors: array<string, list<string>>}
     */
    public function items(string $curriculumId, string $versionId, array $questionIds, string $delivery): array
    {
        $questionIds = array_map(fn (string $id): string => strtolower($id), $questionIds);
        $placed = $this->bank->placedSets($curriculumId, $versionId);
        $rows = QuestionBank::load($questionIds);
        $items = [];
        $errors = [];
        $lineages = [];

        foreach ($questionIds as $index => $id) {
            $path = 'question_ids.'.$index;
            $row = $rows[$id] ?? null;

            if ($row === null
                || $row['content_kind'] !== 'question_set'
                || ! isset($placed[$row['content_id']])
                || ! in_array($row['version_status'], ['published', 'superseded'], true)
                || $row['learning_concept_id'] === null) {
                $errors[$path] = [(string) __('assessment.validation.question_unavailable')];

                continue;
            }

            if (isset($lineages[$row['lineage_id']])) {
                $errors[$path] = [(string) __('assessment.validation.duplicate_lineage')];

                continue;
            }

            $lineages[$row['lineage_id']] = true;

            if ($delivery === 'paper' && ! in_array($row['type'], QuestionBank::PAPER_TYPES, true)) {
                $errors[$path] = [(string) __('assessment.validation.question_not_markable')];

                continue;
            }

            $items[] = ['path' => $path, ...$row];
        }

        return ['items' => $items, 'errors' => $errors];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function window(?string $opensOn, ?string $closesOn, int $maxDays): array
    {
        if (($opensOn === null) !== ($closesOn === null)) {
            return ['opens_on' => [(string) __('assessment.validation.window_pair')]];
        }

        if ($opensOn !== null && $closesOn !== null) {
            $days = (int) round((strtotime($closesOn.' 00:00:00 UTC') - strtotime($opensOn.' 00:00:00 UTC')) / 86400);

            if ($days < 0 || $days > $maxDays) {
                return ['closes_on' => [(string) __('assessment.validation.window_invalid', ['max' => $maxDays])]];
            }
        }

        return [];
    }

    /**
     * @param  iterable<string|null>  $displayNames
     */
    public static function titleNamesChild(string $title, iterable $displayNames): bool
    {
        $title = self::fold($title);

        foreach ($displayNames as $name) {
            $name = self::fold((string) $name);

            if ($name === '') {
                continue;
            }

            $candidates = [$name];

            foreach (preg_split('/\s+/u', $name) ?: [] as $part) {
                $part = (string) preg_replace('/^\p{P}+|\p{P}+$/u', '', $part);

                if (mb_strlen($part) >= 3) {
                    $candidates[] = $part;
                }
            }

            foreach (array_unique($candidates) as $candidate) {
                if (preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote($candidate, '/').'(?![\p{L}\p{M}\p{N}])/u', $title) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function fold(string $text): string
    {
        $normalized = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_C) : $text;

        return trim(mb_strtolower(is_string($normalized) ? $normalized : $text));
    }
}

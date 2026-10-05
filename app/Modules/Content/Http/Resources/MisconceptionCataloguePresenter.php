<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Illuminate\Support\Facades\DB;

/**
 * The MisconceptionCatalogue shape (C1, spec §7.2, §8.4): the catalogue of
 * the shown curriculum version with usage counts of authored content only
 * (D-223; no learner-derived data). Usage is counted against the contents
 * placed under the curriculum's current published version: questions
 * linked to the misconception in placed lessons and refreshers
 * (`lesson_questions`) and in placed question sets (`bank_questions`), and
 * placed practice sets targeting it (`practice_sets`). A fixed number of
 * queries, whatever the size of the catalogue.
 */
final class MisconceptionCataloguePresenter
{
    /** A misconception without a practice set. */
    public const NO_PRACTICE_SET = 'no_practice_set';

    /** A misconception linked by fewer than two questions. */
    public const FEW_LINKS = 'few_links';

    /**
     * @return array{curriculum: array<string, mixed>, curriculum_version: array<string, mixed>|null, misconceptions: list<array<string, mixed>>}
     */
    public static function catalogue(Curriculum $curriculum, ?CurriculumVersion $version, LessonPlacement $placement): array
    {
        $outline = $version === null ? ['concepts' => [], 'misconceptions' => []] : CurriculumOutline::load($version);
        $concepts = [];

        foreach ($outline['concepts'] as $concept) {
            $concepts[$concept['learning_concept_id']] = $concept;
        }

        $usage = self::usage($curriculum, $placement);

        return [
            'curriculum' => CurriculumPresenter::ref($curriculum),
            'curriculum_version' => $version === null ? null : [
                'id' => $version->id,
                'version_number' => $version->version_number,
                'status' => $version->status->value,
                'textbook_edition' => $version->textbook_edition,
            ],
            'misconceptions' => array_map(function (array $misconception) use ($concepts, $usage): array {
                $id = $misconception['learning_misconception_id'];
                $counts = [
                    'lesson_questions' => $usage['lesson_questions'][$id] ?? 0,
                    'bank_questions' => $usage['bank_questions'][$id] ?? 0,
                    'practice_sets' => $usage['practice_sets'][$id] ?? 0,
                ];
                $warnings = [];

                if ($counts['practice_sets'] === 0) {
                    $warnings[] = self::NO_PRACTICE_SET;
                }

                if ($counts['lesson_questions'] + $counts['bank_questions'] < 2) {
                    $warnings[] = self::FEW_LINKS;
                }

                $concept = $concepts[$misconception['learning_concept_id']] ?? null;

                return [
                    'learning_misconception_id' => $id,
                    'key' => $misconception['key'],
                    'position' => $misconception['position'],
                    'concept' => [
                        'learning_concept_id' => $misconception['learning_concept_id'],
                        'key' => $misconception['concept'],
                        'name' => $concept['name'] ?? ['bn' => null, 'en' => null],
                    ],
                    'title' => $misconception['title'],
                    'learner_title' => $misconception['learner_title'],
                    'usage' => $counts,
                    'warnings' => $warnings,
                ];
            }, $outline['misconceptions']),
        ];
    }

    /**
     * Usage counts by misconception under the current published version
     * (all zero without one).
     *
     * @return array{lesson_questions: array<string, int>, bank_questions: array<string, int>, practice_sets: array<string, int>}
     */
    private static function usage(Curriculum $curriculum, LessonPlacement $placement): array
    {
        $current = AnchorMapper::current($curriculum->id)?->id;
        $placed = fn (array $kinds): array => $current === null ? [] : $placement->topicPlacements($curriculum->id, $current, null, $kinds)->pluck('content_version_id')
            ->merge($placement->conceptPlacements($curriculum->id, $current, null, $kinds)->pluck('content_version_id'))
            ->unique()
            ->values()
            ->all();

        $questions = fn (array $versions): array => DB::table('content_check_misconception_links')
            ->whereIn('content_version_id', $versions === [] ? [''] : $versions)
            ->groupBy('learning_misconception_id')
            ->selectRaw('learning_misconception_id, count(distinct content_check_question_id) as n')
            ->pluck('n', 'learning_misconception_id')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();

        $practice = $placed(LessonPlacement::PRACTICE_KINDS);

        return [
            'lesson_questions' => $questions($placed(LessonPlacement::LESSON_KINDS)),
            'bank_questions' => $questions($placed(LessonPlacement::BANK_KINDS)),
            'practice_sets' => DB::table('content_practice_targets')
                ->whereIn('content_version_id', $practice === [] ? [''] : $practice)
                ->groupBy('learning_misconception_id')
                ->selectRaw('learning_misconception_id, count(distinct content_id) as n')
                ->pluck('n', 'learning_misconception_id')
                ->map(fn (mixed $n): int => (int) $n)
                ->all(),
        ];
    }
}

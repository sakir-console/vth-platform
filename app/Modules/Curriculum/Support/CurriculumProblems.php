<?php

namespace App\Modules\Curriculum\Support;

/**
 * What keeps a curriculum version from being submitted or published (spec
 * §5.4 "Submit problems"). Computed from the stored document (a
 * CurriculumOutline); drafts show them on every read. English is
 * all-or-nothing: once any English text exists in the version, every text
 * that Bangla requires needs English as well. The list is capped; the
 * count is the total.
 *
 * Phase 5 (spec §5.1, D-201): every catalogued misconception needs its
 * Bangla `title`, `learner_title` and `guardian_tip`
 * (`misconception_texts_missing`), and the English ones once the version
 * has any English (`english_incomplete`); `teacher_tip` is optional.
 */
final class CurriculumProblems
{
    public const CAP = 50;

    /**
     * @param  array<string, mixed>  $outline  a CurriculumOutline
     * @return array{problems: list<array<string, string>>, problem_count: int}
     */
    public static function of(array $outline, ?int $pageCount): array
    {
        $problems = [];
        $add = function (string $code, array $ids = []) use (&$problems): void {
            $problems[] = ['code' => $code, ...$ids];
        };

        $chapters = $outline['chapters'] ?? [];
        $concepts = $outline['concepts'] ?? [];
        $topics = [];

        foreach ($chapters as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                $topics[] = [$chapter, $topic];
            }
        }

        if (($outline['textbook_title']['bn'] ?? null) === null) {
            $add('textbook_title_missing');
        }

        if ($chapters === []) {
            $add('no_chapters');
        }

        foreach ($chapters as $chapter) {
            if ($chapter['title']['bn'] === null) {
                $add('chapter_title_missing', ['chapter_id' => $chapter['id']]);
            }
        }

        foreach ($chapters as $chapter) {
            if ($chapter['page_start'] === null) {
                $add('chapter_pages_missing', ['chapter_id' => $chapter['id']]);
            }
        }

        foreach ($chapters as $chapter) {
            if ($chapter['topics'] === []) {
                $add('chapter_without_topics', ['chapter_id' => $chapter['id']]);
            }
        }

        foreach ($topics as [, $topic]) {
            if ($topic['title']['bn'] === null) {
                $add('topic_title_missing', ['topic_id' => $topic['id']]);
            }
        }

        foreach ($topics as [, $topic]) {
            if ($topic['page_start'] === null) {
                $add('topic_pages_missing', ['topic_id' => $topic['id']]);
            }
        }

        foreach ($topics as [$chapter, $topic]) {
            if (self::bothPaged($chapter, $topic) && ($topic['page_start'] < $chapter['page_start'] || $topic['page_end'] > $chapter['page_end'])) {
                $add('topic_outside_chapter', ['topic_id' => $topic['id']]);
            }
        }

        foreach ($topics as [, $topic]) {
            if ($topic['concepts'] === []) {
                $add('topic_without_concepts', ['topic_id' => $topic['id']]);
            }
        }

        foreach ($topics as [, $topic]) {
            foreach ($topic['exercises'] as $exercise) {
                if ($topic['page_start'] !== null && ($exercise['page_number'] < $topic['page_start'] || $exercise['page_number'] > $topic['page_end'])) {
                    $add('exercise_outside_topic', ['exercise_id' => $exercise['id']]);
                }
            }
        }

        if ($pageCount !== null) {
            foreach ($chapters as $chapter) {
                if ($chapter['page_end'] !== null && $chapter['page_end'] > $pageCount) {
                    $add('pages_beyond_page_count', ['chapter_id' => $chapter['id']]);
                }

                foreach ($chapter['topics'] as $topic) {
                    if ($topic['page_end'] !== null && $topic['page_end'] > $pageCount) {
                        $add('pages_beyond_page_count', ['topic_id' => $topic['id']]);
                    }
                }
            }
        }

        $taught = array_filter($concepts, fn (array $concept): bool => $concept['role'] === 'taught');

        if ($taught === []) {
            $add('no_taught_concepts');
        }

        foreach ($concepts as $concept) {
            if ($concept['name']['bn'] === null) {
                $add('concept_name_missing', ['learning_concept_id' => $concept['learning_concept_id']]);
            }
        }

        $introduced = [];

        foreach ($topics as [, $topic]) {
            foreach ($topic['concepts'] as $link) {
                if ($link['relation'] === 'introduces') {
                    $introduced[$link['key']] = true;
                }
            }
        }

        foreach ($taught as $concept) {
            if (! isset($introduced[$concept['key']])) {
                $add('taught_concept_not_introduced', ['learning_concept_id' => $concept['learning_concept_id']]);
            }
        }

        foreach ($concepts as $concept) {
            if ($concept['role'] === 'foundation' && $concept['level_number'] === null) {
                $add('foundation_level_missing', ['learning_concept_id' => $concept['learning_concept_id']]);
            }
        }

        $misconceptions = $outline['misconceptions'] ?? [];

        foreach ($misconceptions as $misconception) {
            if (! self::misconceptionComplete($misconception, 'bn')) {
                $add('misconception_texts_missing', ['learning_misconception_id' => $misconception['learning_misconception_id'], 'locale' => 'bn']);
            }
        }

        if (self::hasEnglish($outline)) {
            if (($outline['textbook_title']['en'] ?? null) === null) {
                $add('english_incomplete');
            }

            foreach ($chapters as $chapter) {
                if ($chapter['title']['en'] === null) {
                    $add('english_incomplete', ['chapter_id' => $chapter['id']]);
                }
            }

            foreach ($topics as [, $topic]) {
                if ($topic['title']['en'] === null) {
                    $add('english_incomplete', ['topic_id' => $topic['id']]);
                }
            }

            foreach ($concepts as $concept) {
                if ($concept['name']['en'] === null) {
                    $add('english_incomplete', ['learning_concept_id' => $concept['learning_concept_id']]);
                }
            }

            foreach ($misconceptions as $misconception) {
                if (! self::misconceptionComplete($misconception, 'en')) {
                    $add('english_incomplete', ['learning_misconception_id' => $misconception['learning_misconception_id']]);
                }
            }
        }

        return ['problems' => array_slice($problems, 0, self::CAP), 'problem_count' => count($problems)];
    }

    /**
     * @param  array<string, mixed>  $outline
     */
    public static function hasEnglish(array $outline): bool
    {
        if (($outline['textbook_title']['en'] ?? null) !== null) {
            return true;
        }

        foreach ($outline['chapters'] ?? [] as $chapter) {
            if ($chapter['title']['en'] !== null) {
                return true;
            }

            foreach ($chapter['topics'] as $topic) {
                if ($topic['title']['en'] !== null) {
                    return true;
                }
            }
        }

        foreach ($outline['concepts'] ?? [] as $concept) {
            if ($concept['name']['en'] !== null || $concept['description']['en'] !== null) {
                return true;
            }
        }

        foreach ($outline['misconceptions'] ?? [] as $misconception) {
            foreach (CurriculumOutline::MISCONCEPTION_TEXTS as $field) {
                if (($misconception[$field]['en'] ?? null) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a misconception has the texts every language requires:
     * `title`, `learner_title` and `guardian_tip`.
     *
     * @param  array<string, mixed>  $misconception
     */
    public static function misconceptionComplete(array $misconception, string $locale): bool
    {
        foreach (['title', 'learner_title', 'guardian_tip'] as $field) {
            if (($misconception[$field][$locale] ?? null) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $chapter
     * @param  array<string, mixed>  $topic
     */
    private static function bothPaged(array $chapter, array $topic): bool
    {
        return $chapter['page_start'] !== null && $topic['page_start'] !== null;
    }
}

<?php

namespace App\Modules\Curriculum\Support;

use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Support\Hashing\CanonicalJson;

/**
 * The canonical SHA-256 of a curriculum version's document (spec §5.8,
 * schema vth.curriculum.v1). It is stored at submit, recomputed and compared
 * at publish, and becomes the published document's content hash. Only the
 * reviewed content enters the hash: lineages, numbers, pages, texts,
 * concepts and edges, never row ids or timestamps.
 *
 * Phase 5 (spec §5.1, D-201): the misconception catalogue follows the
 * prerequisites only when the version declares one, sorted by key, so
 * every existing curriculum hash is unchanged; SCHEMA stays the same.
 */
final class CurriculumDocumentHash
{
    public const SCHEMA = 'vth.curriculum.v1';

    public static function forVersion(CurriculumVersion $version): string
    {
        return self::hash([
            'curriculum_id' => $version->curriculum_id,
            'version_number' => $version->version_number,
            'textbook_edition' => $version->textbook_edition,
            'section_term' => $version->section_term->value,
            'page_count' => $version->page_count,
            ...CurriculumOutline::load($version),
        ]);
    }

    /**
     * @param  array<string, mixed>  $snapshot  version fields plus a CurriculumOutline
     */
    public static function hash(array $snapshot): string
    {
        return CanonicalJson::hash(self::document($snapshot));
    }

    /**
     * The hashed document: only the listed keys, in canonical order.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function document(array $snapshot): array
    {
        $chapters = $snapshot['chapters'] ?? [];
        usort($chapters, fn (array $a, array $b): int => [$a['number'], $a['lineage_id']] <=> [$b['number'], $b['lineage_id']]);

        $concepts = $snapshot['concepts'] ?? [];
        usort($concepts, fn (array $a, array $b): int => strcmp((string) $a['key'], (string) $b['key']));

        $prerequisites = $snapshot['prerequisites'] ?? [];
        usort($prerequisites, fn (array $a, array $b): int => strcmp((string) $a['concept'], (string) $b['concept']) ?: strcmp((string) $a['requires'], (string) $b['requires']));

        $document = [
            'schema' => self::SCHEMA,
            'curriculum_id' => $snapshot['curriculum_id'],
            'version_number' => (int) $snapshot['version_number'],
            'textbook_edition' => $snapshot['textbook_edition'],
            'section_term' => $snapshot['section_term'],
            'page_count' => $snapshot['page_count'],
            'textbook_title' => self::text($snapshot['textbook_title'] ?? []),
            'chapters' => array_map(fn (array $chapter): array => [
                'lineage_id' => $chapter['lineage_id'],
                'number' => (int) $chapter['number'],
                'page_start' => $chapter['page_start'],
                'page_end' => $chapter['page_end'],
                'title' => self::text($chapter['title'] ?? []),
                'topics' => array_map(fn (array $topic): array => [
                    'lineage_id' => $topic['lineage_id'],
                    'position' => (int) $topic['position'],
                    'page_start' => $topic['page_start'],
                    'page_end' => $topic['page_end'],
                    'title' => self::text($topic['title'] ?? []),
                    'exercises' => array_map(fn (array $exercise): array => [
                        'lineage_id' => $exercise['lineage_id'],
                        'page_number' => (int) $exercise['page_number'],
                        'label' => $exercise['label'],
                        'position' => (int) $exercise['position'],
                    ], self::sortedBy($topic['exercises'] ?? [], 'position')),
                    'concepts' => array_map(fn (array $link): array => [
                        'key' => $link['key'],
                        'relation' => $link['relation'],
                    ], self::sortedByKey($topic['concepts'] ?? [])),
                ], self::sortedBy($chapter['topics'] ?? [], 'position')),
            ], $chapters),
            'concepts' => array_map(fn (array $concept): array => [
                'key' => $concept['key'],
                'learning_concept_id' => $concept['learning_concept_id'],
                'role' => $concept['role'],
                'level_number' => $concept['level_number'],
                'position' => (int) $concept['position'],
                'name' => self::text($concept['name'] ?? []),
                'description' => self::text($concept['description'] ?? []),
            ], $concepts),
            'prerequisites' => array_map(fn (array $edge): array => [
                'concept' => $edge['concept'],
                'requires' => $edge['requires'],
            ], $prerequisites),
        ];

        $misconceptions = array_values((array) ($snapshot['misconceptions'] ?? []));

        if ($misconceptions !== []) {
            usort($misconceptions, fn (array $a, array $b): int => strcmp((string) $a['key'], (string) $b['key']));
            $document['misconceptions'] = array_map(fn (array $misconception): array => [
                'key' => $misconception['key'],
                'learning_misconception_id' => $misconception['learning_misconception_id'],
                'concept' => $misconception['concept'],
                'position' => (int) $misconception['position'],
                'title' => self::text($misconception['title'] ?? []),
                'learner_title' => self::text($misconception['learner_title'] ?? []),
                'teacher_tip' => self::text($misconception['teacher_tip'] ?? []),
                'guardian_tip' => self::text($misconception['guardian_tip'] ?? []),
            ], $misconceptions);
        }

        return $document;
    }

    /**
     * @param  array<string, string|null>  $text
     * @return array{bn: string|null, en: string|null}
     */
    private static function text(array $text): array
    {
        return ['bn' => $text['bn'] ?? null, 'en' => $text['en'] ?? null];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sortedBy(array $rows, string $field): array
    {
        usort($rows, fn (array $a, array $b): int => [(int) $a[$field], (string) $a['lineage_id']] <=> [(int) $b[$field], (string) $b['lineage_id']]);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sortedByKey(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['key'], (string) $b['key']));

        return $rows;
    }
}

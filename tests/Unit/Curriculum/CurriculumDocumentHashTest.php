<?php

use App\Modules\Curriculum\Support\CurriculumDocumentHash;
use App\Support\Hashing\CanonicalJson;

/*
| Pure unit tests of the curriculum document hash (spec §5.8, schema
| vth.curriculum.v1).
*/

/**
 * @return array<string, mixed>
 */
function curriculumSnapshot(): array
{
    return [
        'curriculum_id' => '01jcurriculum0000000000000',
        'version_number' => 2,
        'textbook_edition' => '২০২৭',
        'section_term' => 'chapter',
        'page_count' => 120,
        'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত', 'en' => null],
        'chapters' => [
            [
                'id' => 'row-id-ignored', 'lineage_id' => 'lc2', 'number' => 5, 'page_start' => 40, 'page_end' => 60,
                'title' => ['en' => null, 'bn' => 'অধ্যায় ৫'],
                'topics' => [],
            ],
            [
                'id' => 'row-id-ignored-too', 'lineage_id' => 'lc1', 'number' => 4, 'page_start' => 20, 'page_end' => 35,
                'title' => ['bn' => 'অধ্যায় ৪', 'en' => null],
                'topics' => [
                    [
                        'id' => 't2', 'lineage_id' => 'lt2', 'position' => 2, 'page_start' => 30, 'page_end' => 35, 'title' => ['bn' => 'বিষয় ২', 'en' => null],
                        'exercises' => [], 'concepts' => [['key' => 'test_division', 'relation' => 'introduces']],
                    ],
                    [
                        'id' => 't1', 'lineage_id' => 'lt1', 'position' => 1, 'page_start' => 26, 'page_end' => 29, 'title' => ['bn' => 'বিষয় ১', 'en' => null],
                        'exercises' => [
                            ['id' => 'e2', 'lineage_id' => 'le2', 'page_number' => 29, 'label' => '4', 'position' => 2],
                            ['id' => 'e1', 'lineage_id' => 'le1', 'page_number' => 28, 'label' => '3', 'position' => 1],
                        ],
                        'concepts' => [['key' => 'test_times_tables', 'relation' => 'practises'], ['key' => 'test_multiplication', 'relation' => 'introduces']],
                    ],
                ],
            ],
        ],
        'concepts' => [
            ['id' => 'x', 'learning_concept_id' => 'lcm', 'key' => 'test_multiplication', 'role' => 'taught', 'level_number' => null, 'position' => 2, 'name' => ['bn' => 'গুণ', 'en' => null], 'description' => ['bn' => null, 'en' => null]],
            ['id' => 'y', 'learning_concept_id' => 'lct', 'key' => 'test_times_tables', 'role' => 'foundation', 'level_number' => 2, 'position' => 1, 'name' => ['bn' => 'নামতা', 'en' => null], 'description' => ['bn' => null, 'en' => null]],
            ['id' => 'z', 'learning_concept_id' => 'lcd', 'key' => 'test_division', 'role' => 'taught', 'level_number' => null, 'position' => 3, 'name' => ['bn' => 'ভাগ', 'en' => null], 'description' => ['bn' => null, 'en' => null]],
        ],
        'prerequisites' => [
            ['concept' => 'test_multiplication', 'requires' => 'test_times_tables'],
            ['concept' => 'test_division', 'requires' => 'test_multiplication'],
        ],
    ];
}

it('builds the canonical document in the pinned order, without row ids', function () {
    $document = CurriculumDocumentHash::document(curriculumSnapshot());

    expect(array_keys($document))->toBe(['schema', 'curriculum_id', 'version_number', 'textbook_edition', 'section_term', 'page_count', 'textbook_title', 'chapters', 'concepts', 'prerequisites'])
        ->and($document['schema'])->toBe('vth.curriculum.v1')
        ->and(array_column($document['chapters'], 'number'))->toBe([4, 5])
        ->and(array_keys($document['chapters'][0]))->toBe(['lineage_id', 'number', 'page_start', 'page_end', 'title', 'topics'])
        ->and(array_column($document['chapters'][0]['topics'], 'lineage_id'))->toBe(['lt1', 'lt2'])
        ->and(array_column($document['chapters'][0]['topics'][0]['exercises'], 'lineage_id'))->toBe(['le1', 'le2'])
        ->and(array_keys($document['chapters'][0]['topics'][0]['exercises'][0]))->toBe(['lineage_id', 'page_number', 'label', 'position'])
        ->and(array_column($document['chapters'][0]['topics'][0]['concepts'], 'key'))->toBe(['test_multiplication', 'test_times_tables'])
        ->and(array_column($document['concepts'], 'key'))->toBe(['test_division', 'test_multiplication', 'test_times_tables'])
        ->and(array_keys($document['concepts'][0]))->toBe(['key', 'learning_concept_id', 'role', 'level_number', 'position', 'name', 'description'])
        ->and($document['prerequisites'])->toBe([
            ['concept' => 'test_division', 'requires' => 'test_multiplication'],
            ['concept' => 'test_multiplication', 'requires' => 'test_times_tables'],
        ])
        ->and(CanonicalJson::encode($document))->not->toContain('row-id-ignored');
});

it('hashes the same document equally whatever the order of its rows', function () {
    $shuffled = curriculumSnapshot();
    $shuffled['chapters'] = array_reverse($shuffled['chapters']);
    $shuffled['chapters'][1]['topics'] = array_reverse($shuffled['chapters'][1]['topics']);
    $shuffled['concepts'] = array_reverse($shuffled['concepts']);
    $shuffled['prerequisites'] = array_reverse($shuffled['prerequisites']);

    expect(CurriculumDocumentHash::hash($shuffled))->toBe(CurriculumDocumentHash::hash(curriculumSnapshot()))
        ->and(CurriculumDocumentHash::hash(curriculumSnapshot()))->toMatch('/^[0-9a-f]{64}$/');
});

it('changes the hash when reviewed content changes', function (callable $change) {
    $changed = curriculumSnapshot();
    $change($changed);

    expect(CurriculumDocumentHash::hash($changed))->not->toBe(CurriculumDocumentHash::hash(curriculumSnapshot()));
})->with([
    'a chapter title' => [function (array &$s) {
        $s['chapters'][1]['title']['bn'] = 'বদলানো অধ্যায়';
    }],
    'an English title' => [function (array &$s) {
        $s['textbook_title']['en'] = 'Test mathematics';
    }],
    'a topic page' => [function (array &$s) {
        $s['chapters'][1]['topics'][1]['page_start'] = 27;
    }],
    'an exercise label' => [function (array &$s) {
        $s['chapters'][1]['topics'][1]['exercises'][1]['label'] = '5';
    }],
    'a topic relation' => [function (array &$s) {
        $s['chapters'][1]['topics'][1]['concepts'][0]['relation'] = 'introduces';
    }],
    'a concept level' => [function (array &$s) {
        $s['concepts'][1]['level_number'] = 1;
    }],
    'an edge' => [function (array &$s) {
        array_pop($s['prerequisites']);
    }],
    'the page count' => [function (array &$s) {
        $s['page_count'] = 121;
    }],
    'the version number' => [function (array &$s) {
        $s['version_number'] = 3;
    }],
]);

it('ignores row ids and texts that are not part of the document', function () {
    $renamed = curriculumSnapshot();
    $renamed['chapters'][0]['id'] = 'another-row-id';
    $renamed['concepts'][0]['id'] = 'another-concept-row';

    expect(CurriculumDocumentHash::hash($renamed))->toBe(CurriculumDocumentHash::hash(curriculumSnapshot()));
});

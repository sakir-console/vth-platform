<?php

use App\Modules\Content\Support\ContentDocumentHash;
use App\Support\Hashing\CanonicalJson;

/*
| Pure unit tests of the lesson document hash (spec §5.8, schema
| vth.content.v1).
*/

/**
 * @param  array<string, mixed>  $translation
 * @return array{body: array<string, mixed>, audio_media_id: string|null}
 */
function hashedTranslation(array $translation, ?string $audio = null): array
{
    return ['body' => $translation, 'audio_media_id' => $audio];
}

/**
 * @return array<string, mixed>
 */
function lessonSnapshot(): array
{
    $empty = ['simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []];

    return [
        'content_id' => '01jcontent00000000000000000',
        'version_number' => 2,
        'kind' => 'lesson',
        'anchor' => 'topic',
        'curriculum_version_id' => '01jcurriculumversion000000',
        'curriculum_topic_id' => '01jtopic000000000000000000',
        'curriculum_exercise_id' => null,
        'page_start' => 2,
        'page_end' => 4,
        'estimated_minutes' => 10,
        'title' => ['en' => null, 'bn' => 'পরীক্ষামূলক পাঠ'],
        'summary' => ['bn' => null, 'en' => null],
        'concepts' => ['01jconceptb000000000000000', '01jconcepta000000000000000'],
        'variants' => [
            'primary' => [
                [
                    'id' => 'row-id-b', 'lineage_id' => 'lb', 'type' => 'audio', 'position' => 3, 'settings' => [], 'image_media_id' => null,
                    'translations' => ['bn' => hashedTranslation(['transcript' => 'শোনো'], 'audio1'), 'en' => null],
                ],
                [
                    'id' => 'row-id-a', 'lineage_id' => 'la', 'type' => 'heading', 'position' => 1, 'settings' => [], 'image_media_id' => null,
                    'translations' => ['bn' => hashedTranslation(['text' => 'গুণ']), 'en' => null],
                ],
                [
                    'id' => 'row-id-c', 'lineage_id' => 'lc', 'type' => 'image', 'position' => 2, 'settings' => ['decorative' => false], 'image_media_id' => 'image1',
                    'translations' => ['bn' => hashedTranslation(['alt' => 'ছবি', 'caption' => null]), 'en' => null],
                ],
            ],
            ...$empty,
        ],
        'media' => ['audio1' => str_repeat('a', 64), 'image1' => str_repeat('b', 64)],
    ];
}

it('builds the canonical document of schema vth.content.v1', function () {
    $document = ContentDocumentHash::document(lessonSnapshot());

    expect($document['schema'])->toBe('vth.content.v1')
        ->and(array_keys($document))->toBe([
            'schema', 'content_id', 'version_number', 'kind', 'anchor', 'curriculum_version_id', 'curriculum_topic_id', 'curriculum_exercise_id',
            'page_start', 'page_end', 'estimated_minutes', 'title', 'summary', 'concepts', 'variants',
        ])
        ->and($document['title'])->toBe(['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null])
        ->and($document['concepts'])->toBe(['01jconcepta000000000000000', '01jconceptb000000000000000'])
        ->and(array_keys($document['variants']))->toBe(['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'])
        ->and(array_column($document['variants']['primary'], 'lineage_id'))->toBe(['la', 'lc', 'lb'])
        ->and($document['variants']['primary'][0])->toBe([
            'lineage_id' => 'la', 'type' => 'heading', 'settings' => null, 'image' => null,
            'translations' => ['bn' => ['text' => 'গুণ', 'audio' => null], 'en' => null],
        ])
        ->and($document['variants']['primary'][1]['settings'])->toBe(['decorative' => false])
        ->and($document['variants']['primary'][1]['image'])->toBe(['media_id' => 'image1', 'sha256' => str_repeat('b', 64)])
        ->and($document['variants']['primary'][2]['translations']['bn'])->toBe(['transcript' => 'শোনো', 'audio' => ['media_id' => 'audio1', 'sha256' => str_repeat('a', 64)]]);
});

it('hashes the canonical document with CanonicalJson', function () {
    expect(ContentDocumentHash::hash(lessonSnapshot()))
        ->toBe(CanonicalJson::hash(ContentDocumentHash::document(lessonSnapshot())))
        ->toMatch('/^[0-9a-f]{64}$/');
});

it('ignores row ids, key order and block order in the input', function () {
    $snapshot = lessonSnapshot();
    $other = $snapshot;
    $other['variants']['primary'] = array_reverse(array_map(fn (array $block): array => [...$block, 'id' => 'another-'.$block['id']], $snapshot['variants']['primary']));
    $other['title'] = ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null];
    $other['concepts'] = array_reverse($snapshot['concepts']);

    expect(ContentDocumentHash::hash($other))->toBe(ContentDocumentHash::hash($snapshot));
});

it('never hashes an audio_media_id inside a body, so input and stored bodies agree', function () {
    $snapshot = lessonSnapshot();
    $withId = $snapshot;
    $withId['variants']['primary'][0]['translations']['bn']['body']['audio_media_id'] = 'audio1';

    expect(ContentDocumentHash::hash($withId))->toBe(ContentDocumentHash::hash($snapshot))
        ->and(json_encode(ContentDocumentHash::document($withId)))->not->toContain('audio_media_id');
});

it('changes with any hashed value', function (callable $change) {
    $snapshot = lessonSnapshot();

    expect(ContentDocumentHash::hash($change($snapshot)))->not->toBe(ContentDocumentHash::hash($snapshot));
})->with([
    'the title' => [fn (array $s) => [...$s, 'title' => ['bn' => 'অন্য পাঠ', 'en' => null]]],
    'the pin' => [fn (array $s) => [...$s, 'curriculum_version_id' => '01jother000000000000000000']],
    'the version number' => [fn (array $s) => [...$s, 'version_number' => 3]],
    'the minutes' => [fn (array $s) => [...$s, 'estimated_minutes' => 11]],
    'a concept' => [fn (array $s) => [...$s, 'concepts' => ['01jconcepta000000000000000']]],
    'the audio file' => [fn (array $s) => [...$s, 'media' => [...$s['media'], 'audio1' => str_repeat('c', 64)]]],
    'the image file' => [fn (array $s) => [...$s, 'media' => [...$s['media'], 'image1' => str_repeat('c', 64)]]],
    'a lineage' => [function (array $s) {
        $s['variants']['primary'][1]['lineage_id'] = 'lz';

        return $s;
    }],
    'a block moved to another variant' => [function (array $s) {
        $s['variants']['simpler_words'] = [array_pop($s['variants']['primary'])];

        return $s;
    }],
    'a block text' => [function (array $s) {
        $s['variants']['primary'][1]['translations']['bn']['body']['text'] = 'ভাগ';

        return $s;
    }],
    'an English body' => [function (array $s) {
        $s['variants']['primary'][1]['translations']['en'] = hashedTranslation(['text' => 'Times']);

        return $s;
    }],
    'the decorative flag' => [function (array $s) {
        $s['variants']['primary'][2]['settings'] = ['decorative' => true];

        return $s;
    }],
]);

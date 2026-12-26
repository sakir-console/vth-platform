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

// ---------------------------------------------------------------------------
// Phase 4 (spec §5.3, D-153): check questions and pre-made slides
// ---------------------------------------------------------------------------

const P4_PINNED_LESSON_SHA256 = '76680cf142c3df8ad455dc425a06c4577897c10eef556c50c6d53e94e773b0fc';

/**
 * CheckQuestionSnapshot entries: a match question and a choice question,
 * out of order.
 *
 * @return list<array<string, mixed>>
 */
function p4HashedQuestions(): array
{
    return [
        [
            'id' => 'question-b', 'lineage_id' => 'qb', 'position' => 2, 'type' => 'match', 'number_answer' => null, 'learning_concept_id' => '01jconcepta000000000000000',
            'translations' => ['bn' => ['prompt' => 'মিল করো', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null],
            'options' => [],
            'items' => [
                ['id' => 'item-1', 'lineage_id' => 'i1', 'position' => 1, 'translations' => ['bn' => ['text' => '৩ × ২', 'match_text' => '৬', 'feedback' => null], 'en' => null]],
                ['id' => 'item-2', 'lineage_id' => 'i2', 'position' => 2, 'translations' => ['bn' => ['text' => '৩ × ৩', 'match_text' => '৯', 'feedback' => 'গুনে দেখো'], 'en' => null]],
            ],
        ],
        [
            'id' => 'question-a', 'lineage_id' => 'qa', 'position' => 1, 'type' => 'choice', 'number_answer' => null, 'learning_concept_id' => '01jconceptb000000000000000',
            'translations' => ['bn' => ['prompt' => '৩ × ৪ কত?', 'explanation' => 'চারটি করে তিন সারি', 'hint' => null], 'en' => null],
            'options' => [
                ['id' => 'option-2', 'lineage_id' => 'o2', 'position' => 2, 'is_correct' => false, 'translations' => ['bn' => ['text' => '৭', 'feedback' => 'যোগ নয়, গুণ'], 'en' => null]],
                ['id' => 'option-1', 'lineage_id' => 'o1', 'position' => 1, 'is_correct' => true, 'translations' => ['bn' => ['text' => '১২', 'feedback' => null], 'en' => null]],
            ],
            'items' => [],
        ],
    ];
}

/**
 * SlideSnapshot entries of all five variants: a narrated picture and a
 * Lottie, out of order.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function p4HashedSlides(): array
{
    return [
        'primary' => [],
        'simpler_words' => [
            [
                'id' => 'slide-2', 'lineage_id' => 's2', 'position' => 2, 'type' => 'lottie', 'hold_seconds' => 4, 'loop' => false, 'still_frame' => 'last',
                'translations' => ['bn' => ['visual_media_id' => 'lottie1', 'alt' => 'গোনা', 'caption' => null, 'transcript' => null, 'audio_media_id' => null], 'en' => null],
            ],
            [
                'id' => 'slide-1', 'lineage_id' => 's1', 'position' => 1, 'type' => 'image', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null,
                'translations' => ['bn' => ['visual_media_id' => 'image1', 'alt' => 'আম', 'caption' => '৩ × ৪', 'transcript' => 'তিন সারি', 'audio_media_id' => 'audio1'], 'en' => null],
            ],
        ],
        'drawing' => [],
        'real_life' => [],
        'small_steps' => [],
    ];
}

/**
 * @return array<string, mixed>
 */
function p4LessonWith(bool $questions, bool $slides): array
{
    $snapshot = lessonSnapshot();
    $snapshot['media']['lottie1'] = str_repeat('d', 64);

    if ($questions) {
        $snapshot['check_questions'] = p4HashedQuestions();
    }

    if ($slides) {
        $snapshot['slides'] = p4HashedSlides();
    }

    return $snapshot;
}

it('keeps the pinned Phase 3 hash with no questions and no slides', function () {
    $empty = ['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []];

    expect(ContentDocumentHash::hash(lessonSnapshot()))->toBe(P4_PINNED_LESSON_SHA256)
        ->and(ContentDocumentHash::hash([...lessonSnapshot(), 'check_questions' => []]))->toBe(P4_PINNED_LESSON_SHA256)
        ->and(ContentDocumentHash::hash([...lessonSnapshot(), 'slides' => $empty]))->toBe(P4_PINNED_LESSON_SHA256)
        ->and(ContentDocumentHash::hash([...lessonSnapshot(), 'check_questions' => [], 'slides' => $empty]))->toBe(P4_PINNED_LESSON_SHA256)
        ->and(ContentDocumentHash::document([...lessonSnapshot(), 'check_questions' => [], 'slides' => $empty]))->toBe(ContentDocumentHash::document(lessonSnapshot()));
});

it('appends check questions and then slides after the variants, only when present', function () {
    $keys = fn (array $snapshot): array => array_slice(array_keys(ContentDocumentHash::document($snapshot)), -3);

    expect($keys(p4LessonWith(true, false)))->toBe(['concepts', 'variants', 'check_questions'])
        ->and($keys(p4LessonWith(false, true)))->toBe(['concepts', 'variants', 'slides'])
        ->and($keys(p4LessonWith(true, true)))->toBe(['variants', 'check_questions', 'slides'])
        ->and(ContentDocumentHash::document(p4LessonWith(true, true))['schema'])->toBe('vth.content.v1');
});

it('builds canonical questions and slides by position without row ids', function () {
    $document = ContentDocumentHash::document(p4LessonWith(true, true));

    expect(array_column($document['check_questions'], 'lineage_id'))->toBe(['qa', 'qb'])
        ->and($document['check_questions'][0])->toBe([
            'lineage_id' => 'qa', 'type' => 'choice', 'learning_concept_id' => '01jconceptb000000000000000', 'number_answer' => null,
            'translations' => ['bn' => ['prompt' => '৩ × ৪ কত?', 'explanation' => 'চারটি করে তিন সারি', 'hint' => null], 'en' => null],
            'options' => [
                ['lineage_id' => 'o1', 'is_correct' => true, 'translations' => ['bn' => ['text' => '১২', 'feedback' => null], 'en' => null]],
                ['lineage_id' => 'o2', 'is_correct' => false, 'translations' => ['bn' => ['text' => '৭', 'feedback' => 'যোগ নয়, গুণ'], 'en' => null]],
            ],
            'items' => [],
        ])
        ->and(array_column($document['check_questions'][1]['items'], 'lineage_id'))->toBe(['i1', 'i2'])
        ->and(array_keys($document['slides']))->toBe(['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'])
        ->and(array_column($document['slides']['simpler_words'], 'lineage_id'))->toBe(['s1', 's2'])
        ->and($document['slides']['simpler_words'][0])->toBe([
            'lineage_id' => 's1', 'type' => 'image', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null,
            'translations' => ['bn' => [
                'visual' => ['media_id' => 'image1', 'sha256' => str_repeat('b', 64)], 'alt' => 'আম', 'caption' => '৩ × ৪',
                'transcript' => 'তিন সারি', 'audio' => ['media_id' => 'audio1', 'sha256' => str_repeat('a', 64)],
            ], 'en' => null],
        ])
        ->and($document['slides']['simpler_words'][1]['translations']['bn']['visual'])->toBe(['media_id' => 'lottie1', 'sha256' => str_repeat('d', 64)])
        ->and(json_encode($document))->not->toContain('question-')->not->toContain('option-')->not->toContain('item-')->not->toContain('slide-');
});

it('changes with any question or slide field', function (callable $change) {
    $snapshot = p4LessonWith(true, true);

    expect(ContentDocumentHash::hash($change($snapshot)))->not->toBe(ContentDocumentHash::hash($snapshot));
})->with([
    'a prompt' => [function (array $s) {
        $s['check_questions'][1]['translations']['bn']['prompt'] = '৩ × ৫ কত?';

        return $s;
    }],
    'an option text' => [function (array $s) {
        $s['check_questions'][1]['options'][0]['translations']['bn']['text'] = '৮';

        return $s;
    }],
    'a feedback' => [function (array $s) {
        $s['check_questions'][1]['options'][0]['translations']['bn']['feedback'] = 'আবার গোনো';

        return $s;
    }],
    'the correct option' => [function (array $s) {
        $s['check_questions'][1]['options'][0]['is_correct'] = true;
        $s['check_questions'][1]['options'][1]['is_correct'] = false;

        return $s;
    }],
    'a question lineage' => [function (array $s) {
        $s['check_questions'][0]['lineage_id'] = 'qz';

        return $s;
    }],
    'a concept' => [function (array $s) {
        $s['check_questions'][0]['learning_concept_id'] = null;

        return $s;
    }],
    'a number answer' => [function (array $s) {
        $s['check_questions'][0]['number_answer'] = 12;

        return $s;
    }],
    'an item text' => [function (array $s) {
        $s['check_questions'][0]['items'][0]['translations']['bn']['text'] = '৩ × ১';

        return $s;
    }],
    'a match text' => [function (array $s) {
        $s['check_questions'][0]['items'][0]['translations']['bn']['match_text'] = '৩';

        return $s;
    }],
    'the item order' => [function (array $s) {
        $s['check_questions'][0]['items'][0]['position'] = 3;

        return $s;
    }],
    'a slide visual' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['bn']['visual_media_id'] = 'image2';

        return $s;
    }],
    'the picture file' => [fn (array $s) => [...$s, 'media' => [...$s['media'], 'image1' => str_repeat('e', 64)]]],
    'the Lottie file' => [fn (array $s) => [...$s, 'media' => [...$s['media'], 'lottie1' => str_repeat('e', 64)]]],
    'an English row reusing the Bangla visual' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['en'] = [...$s['slides']['simpler_words'][1]['translations']['bn'], 'alt' => 'Mangoes'];

        return $s;
    }],
    'an alt text' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['bn']['alt'] = 'আমের ছবি';

        return $s;
    }],
    'a caption' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['bn']['caption'] = null;

        return $s;
    }],
    'a transcript' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['bn']['transcript'] = 'তিনটি সারি';

        return $s;
    }],
    'the narration' => [function (array $s) {
        $s['slides']['simpler_words'][1]['translations']['bn']['audio_media_id'] = null;

        return $s;
    }],
    'a hold' => [function (array $s) {
        $s['slides']['simpler_words'][0]['hold_seconds'] = 5;

        return $s;
    }],
    'the loop' => [function (array $s) {
        $s['slides']['simpler_words'][0]['loop'] = true;

        return $s;
    }],
    'the still frame' => [function (array $s) {
        $s['slides']['simpler_words'][0]['still_frame'] = 'first';

        return $s;
    }],
    'a slide position' => [function (array $s) {
        $s['slides']['simpler_words'][0]['position'] = 0;

        return $s;
    }],
    'a slide moved to another variant' => [function (array $s) {
        $s['slides']['primary'] = [array_pop($s['slides']['simpler_words'])];

        return $s;
    }],
]);

// ---------------------------------------------------------------------------
// Phase 5 (spec §5.2, D-202): misconception links and the practice target
// ---------------------------------------------------------------------------

/**
 * The Phase 4 questions with links: the wrong choice option linked, and a
 * number question (answer 12) with two wrong numbers out of order.
 *
 * @return array<string, mixed>
 */
function p5HashedLinkedLesson(): array
{
    $snapshot = p4LessonWith(true, false);
    $snapshot['check_questions'][1]['options'][0]['learning_misconception_id'] = '01jmisconceptiona000000000';
    $snapshot['check_questions'][1]['options'][1]['learning_misconception_id'] = null;
    $snapshot['check_questions'][0]['wrong_numbers'] = [];
    $snapshot['check_questions'][] = [
        'id' => 'question-c', 'lineage_id' => 'qc', 'position' => 3, 'type' => 'number', 'number_answer' => 12, 'learning_concept_id' => '01jconceptb000000000000000',
        'translations' => ['bn' => ['prompt' => '৩ × ৪ = ?', 'explanation' => 'চারটি করে তিন সারি', 'hint' => 'গুনে দেখো'], 'en' => null],
        'options' => [], 'items' => [],
        'wrong_numbers' => [
            ['value' => 9, 'learning_misconception_id' => '01jmisconceptiona000000000'],
            ['value' => 7, 'learning_misconception_id' => '01jmisconceptionb000000000'],
        ],
    ];

    return $snapshot;
}

/**
 * A practice set: the Phase 4 questions and a target.
 *
 * @return array<string, mixed>
 */
function p5HashedPracticeSnapshot(): array
{
    return [...p4LessonWith(true, false), 'kind' => 'practice', 'estimated_minutes' => 3, 'practice_target' => '01jmisconceptiona000000000'];
}

it('keeps the pinned hashes when no link, wrong number or target is set', function () {
    $empty = p4LessonWith(true, false);
    $withEmptyKeys = $empty;
    $withEmptyKeys['practice_target'] = null;

    foreach ($withEmptyKeys['check_questions'] as $index => $question) {
        $withEmptyKeys['check_questions'][$index]['wrong_numbers'] = [];

        foreach ($question['options'] as $o => $option) {
            $withEmptyKeys['check_questions'][$index]['options'][$o]['learning_misconception_id'] = null;
        }
    }

    expect(ContentDocumentHash::hash([...lessonSnapshot(), 'practice_target' => null]))->toBe(P4_PINNED_LESSON_SHA256)
        ->and(ContentDocumentHash::document($withEmptyKeys))->toBe(ContentDocumentHash::document($empty))
        ->and(json_encode(ContentDocumentHash::document($withEmptyKeys)))->not->toContain('learning_misconception_id')->not->toContain('wrong_numbers')->not->toContain('practice_target');
});

it('adds a link to its option, wrong numbers by value and the target after the slides', function () {
    $linked = ContentDocumentHash::document(p5HashedLinkedLesson());
    $choice = $linked['check_questions'][0];

    expect(array_keys($choice['options'][1]))->toBe(['lineage_id', 'is_correct', 'translations', 'learning_misconception_id'])
        ->and(array_keys($choice['options'][0]))->toBe(['lineage_id', 'is_correct', 'translations'])
        ->and($choice)->not->toHaveKey('wrong_numbers')
        ->and($linked['check_questions'][2]['wrong_numbers'])->toBe([
            ['value' => 7, 'learning_misconception_id' => '01jmisconceptionb000000000'],
            ['value' => 9, 'learning_misconception_id' => '01jmisconceptiona000000000'],
        ])
        ->and(array_keys($linked['check_questions'][2]))->toBe(['lineage_id', 'type', 'learning_concept_id', 'number_answer', 'translations', 'options', 'items', 'wrong_numbers'])
        ->and(ContentDocumentHash::hash(p5HashedLinkedLesson()))->toBe('a9fc991c8d3d5f3bf3b5df7603f8434b5cc3e44ab43d1d522dff224d6dff4eac')
        ->and(ContentDocumentHash::hash(p5HashedLinkedLesson()))->not->toBe(ContentDocumentHash::hash(p4LessonWith(true, false)));

    $practice = ContentDocumentHash::document([...p5HashedPracticeSnapshot(), 'slides' => p4HashedSlides()]);

    expect(array_slice(array_keys($practice), -3))->toBe(['check_questions', 'slides', 'practice_target'])
        ->and($practice['practice_target'])->toBe('01jmisconceptiona000000000')
        ->and(array_slice(array_keys(ContentDocumentHash::document(p5HashedPracticeSnapshot())), -2))->toBe(['check_questions', 'practice_target'])
        ->and(ContentDocumentHash::hash(p5HashedPracticeSnapshot()))->toBe('22e5a3e8988ca6f6fd68bb8b445301c7bbdd0dea7de395436b000ce8309d4071');
});

it('changes with any link, wrong number or target', function (callable $change, string $fixture) {
    $snapshot = $fixture === 'practice' ? p5HashedPracticeSnapshot() : p5HashedLinkedLesson();

    expect(ContentDocumentHash::hash($change($snapshot)))->not->toBe(ContentDocumentHash::hash($snapshot));
})->with([
    'a link' => [function (array $s) {
        $s['check_questions'][1]['options'][0]['learning_misconception_id'] = '01jmisconceptionb000000000';

        return $s;
    }, 'lesson'],
    'a wrong number' => [function (array $s) {
        $s['check_questions'][2]['wrong_numbers'][0]['value'] = 8;

        return $s;
    }, 'lesson'],
    'a wrong number misconception' => [function (array $s) {
        $s['check_questions'][2]['wrong_numbers'][1]['learning_misconception_id'] = '01jmisconceptiona000000000';

        return $s;
    }, 'lesson'],
    'the target' => [function (array $s) {
        $s['practice_target'] = '01jmisconceptionb000000000';

        return $s;
    }, 'practice'],
]);

// ——— Interactive scenes (O-16): a document is pinned by value, not only compared with the code that made it ———

/**
 * A small scene written out in full, not the shared fixture, so that no edit of a helper moves the pins below.
 * Its first picture in use (the base) sorts after its layer picture.
 *
 * @return array<string, mixed>
 */
function pinnedScene(): array
{
    return [
        'v' => 1, 'size' => ['w' => 1280, 'h' => 720], 'start' => 's1',
        'slides' => [[
            'key' => 's1', 'alt' => 'প্রথম স্লাইড', 'altAuto' => true, 'base' => '01j0000000000000000000000b',
            'layers' => [['key' => 'l1', 'media' => '01j0000000000000000000000a', 'x' => 4, 'y' => 6, 'w' => 40, 'h' => 30, 'label' => null, 'hidden' => true]],
            'hotspots' => [['key' => 'h1', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 64, 'label' => 'পরের', 'jump' => ['end' => true], 'steps' => [['at' => 0, 'op' => 'show', 'layer' => 'l1']], 'layer' => null]],
            'animations' => [['layer' => 'l1', 'effect' => ['kind' => 'rotate', 'keyframes' => [[0, 0], [0.5, 5], [1, 0]], 'dur' => 500, 'repeat' => 'indefinite', 'delay' => 0]]],
            'onEnter' => [],
        ]],
    ];
}

/**
 * A snapshot with one slide row in the primary variant.
 *
 * @param  array<string, mixed>  $slide
 * @param  array<string, string>  $media
 * @return array<string, mixed>
 */
function slideSnapshot(array $slide, array $media): array
{
    $empty = ['simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []];

    return [
        'content_id' => '01jcontent00000000000000000', 'version_number' => 1, 'kind' => 'lesson', 'anchor' => 'topic',
        'curriculum_version_id' => '01jcurriculumversion000000', 'curriculum_topic_id' => '01jtopic000000000000000000', 'curriculum_exercise_id' => null,
        'page_start' => null, 'page_end' => null, 'estimated_minutes' => null,
        'title' => ['bn' => 'ক', 'en' => null], 'summary' => ['bn' => null, 'en' => null], 'concepts' => [],
        'variants' => ['primary' => [], ...$empty],
        'slides' => ['primary' => [$slide], ...$empty],
        'media' => $media,
    ];
}

/**
 * @return array<string, mixed>
 */
function sceneSlideRow(): array
{
    return [
        'id' => 'row', 'lineage_id' => '01jlineage0000000000000000', 'position' => 1, 'type' => 'scene', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null,
        'translations' => ['bn' => [
            'visual_media_id' => '01j0000000000000000000000b', 'alt' => 'প্রথম স্লাইড', 'caption' => null, 'transcript' => null, 'audio_media_id' => null, 'scene' => pinnedScene(),
        ], 'en' => null],
    ];
}

it('pins the hash of a scene document and the exact canonical form of its row', function () {
    $a = str_repeat('a', 64);
    $b = str_repeat('b', 64);
    $input = slideSnapshot(sceneSlideRow(), ['01j0000000000000000000000a' => $a, '01j0000000000000000000000b' => $b]);
    $row = ContentDocumentHash::document($input)['slides']['primary'][0]['translations']['bn'];

    // The canonical form of the row, written out by hand: keys sorted, the scene whole, then its pictures sorted by id.
    $expected = '{"alt":"প্রথম স্লাইড","audio":null,"caption":null,'
        .'"scene":{"size":{"h":720,"w":1280},"slides":[{"alt":"প্রথম স্লাইড","altAuto":true,'
        .'"animations":[{"effect":{"delay":0,"dur":500,"keyframes":[[0,0],[0.5,5],[1,0]],"kind":"rotate","repeat":"indefinite"},"layer":"l1"}],'
        .'"base":"01j0000000000000000000000b",'
        .'"hotspots":[{"h":64,"jump":{"end":true},"key":"h1","label":"পরের","layer":null,"steps":[{"at":0,"layer":"l1","op":"show"}],"w":100,"x":0,"y":0}],'
        .'"key":"s1","layers":[{"h":30,"hidden":true,"key":"l1","label":null,"media":"01j0000000000000000000000a","w":40,"x":4,"y":6}],"onEnter":[]}],"start":"s1","v":1},'
        .'"scene_media":[{"media_id":"01j0000000000000000000000a","sha256":"'.$a.'"},{"media_id":"01j0000000000000000000000b","sha256":"'.$b.'"}],'
        .'"transcript":null,"visual":{"media_id":"01j0000000000000000000000b","sha256":"'.$b.'"}}';

    expect(array_keys($row))->toBe(['visual', 'alt', 'caption', 'transcript', 'audio', 'scene', 'scene_media'])
        // The base is used first and sorts last: only the sort puts the layer picture before it.
        ->and(array_column($row['scene_media'], 'media_id'))->toBe(['01j0000000000000000000000a', '01j0000000000000000000000b'])
        ->and(CanonicalJson::encode($row))->toBe($expected)
        ->and(ContentDocumentHash::hash($input))->toBe('93b6a7298f02abbc85db94565412ea9fac5e504372eb9d52c4a0198c6e19d5a7');

    // The bytes of a layer picture are part of the hash.
    $input['media']['01j0000000000000000000000a'] = str_repeat('c', 64);

    expect(ContentDocumentHash::hash($input))->toBe('30936096f99795b44a50bb0539cca3adcfeccc9fff7476cba5c36a7488ab86c9');
});

it('hashes a slide row without a scene exactly as before: no scene entries at all', function () {
    $row = sceneSlideRow();
    $row['type'] = 'image';
    $row['hold_seconds'] = 6;
    unset($row['translations']['bn']['scene']);
    $input = slideSnapshot($row, ['01j0000000000000000000000b' => str_repeat('b', 64)]);
    $translation = ContentDocumentHash::document($input)['slides']['primary'][0]['translations']['bn'];

    expect(array_keys($translation))->toBe(['visual', 'alt', 'caption', 'transcript', 'audio'])
        ->and(ContentDocumentHash::hash($input))->toBe('aa7bfaf939625b1280d95c51b90f2ee1a21bd630bdb95239a9744dfd12b116a0');

    $row['translations']['bn']['scene'] = null;

    expect(ContentDocumentHash::hash(slideSnapshot($row, $input['media'])))->toBe(ContentDocumentHash::hash($input));
});

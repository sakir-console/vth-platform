<?php

/*
| Block schemas through the document API (Phase 3, spec §5.5, §5.6, §5.7):
| one dataset per block type and field. Valid blocks are saved and come
| back cleaned (control and bidi characters stripped, line endings
| normalised, empty entries dropped, limits counted after cleaning);
| invalid blocks are refused with 422 `validation.failed` at the path of
| the offending field and nothing is saved. Every block is appended to a
| complete document as `variants.primary.2`.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\ContentBlock;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->outline = lessonOutline($this->author, curriculumReviewer());
    $this->draft = lessonDraftVia($this, $this->author, $this->outline);
    $this->media = [
        'image' => mediaAssetFor($this->author, MediaKind::Image)->id,
        'audio' => mediaAssetFor($this->author, MediaKind::Audio)->id,
    ];
});

if (! function_exists('saveWithExtraBlock')) {
    /**
     * Saves the draft's complete document with one more primary block.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $block
     */
    function saveWithExtraBlock(TestCase $test, User $author, array $draft, array $block): TestResponse
    {
        actAs($test, $author);
        $document = lessonDocument($draft);
        $document['variants']['primary'][] = $block;

        return saveLessonVia($test, $draft['id'], $document);
    }
}

it('accepts each block type and returns it cleaned', function (callable $make) {
    [$block, $expectedBody, $expectedSettings] = $make($this->media);

    $saved = saveWithExtraBlock($this, $this->author, $this->draft, $block)->assertOk();
    $returned = $saved->json('data.variants.primary.2');

    expect($returned['type'])->toBe($block['type'])
        ->and($returned['translations']['bn'])->toBe($expectedBody)
        ->and($returned['translations']['en'])->toBeNull()
        ->and((array) $returned['settings'])->toBe($expectedSettings)
        ->and($returned['image_media_id'])->toBe($block['image_media_id'])
        ->and(ContentBlock::query()->where('content_version_id', $this->draft['id'])->count())->toBe(3);
})->with([
    'heading' => [fn (array $m) => [blockInput('heading', ['text' => 'গুণ কী']), ['text' => 'গুণ কী'], []]],
    'heading at 120 characters after cleaning' => [fn (array $m) => [
        blockInput('heading', ['text' => str_repeat('ক', 120)."\u{0007}\u{202E}"]), ['text' => str_repeat('ক', 120)], [],
    ]],
    'heading with control and bidi characters' => [fn (array $m) => [
        blockInput('heading', ['text' => "\u{202A}গুণ\u{0000} কী\u{2069}\u{2066}"]), ['text' => 'গুণ কী'], [],
    ]],
    'heading composed to NFC' => [fn (array $m) => [blockInput('heading', ['text' => "Cafe\u{0301}"]), ['text' => "Caf\u{00E9}"], []]],
    'paragraph keeps the space between spans and drops empty spans' => [fn (array $m) => [
        blockInput('paragraph', ['spans' => [['text' => 'এক ', 'strong' => false], ['text' => "\u{0007}", 'strong' => true], ['text' => 'দুই', 'strong' => true]]]),
        ['spans' => [['text' => 'এক ', 'strong' => false], ['text' => 'দুই', 'strong' => true]]], [],
    ]],
    'paragraph at 20 spans and 2000 characters' => [fn (array $m) => [
        blockInput('paragraph', ['spans' => array_fill(0, 20, ['text' => str_repeat('ক', 100), 'strong' => false])]),
        ['spans' => array_fill(0, 20, ['text' => str_repeat('ক', 100), 'strong' => false])], [],
    ]],
    'steps drop empty items and normalise line endings' => [fn (array $m) => [
        blockInput('steps', ['items' => ['এক', '', "দুই\r\nতিন", "চার\r\n\r\n\r\n\r\n\r\nপাঁচ"]]),
        ['items' => ['এক', "দুই\nতিন", "চার\n\n\nপাঁচ"]], [],
    ]],
    'steps at 10 items of 300 characters' => [fn (array $m) => [
        blockInput('steps', ['items' => array_fill(0, 10, str_repeat('ক', 300))]), ['items' => array_fill(0, 10, str_repeat('ক', 300))], [],
    ]],
    'example with steps' => [fn (array $m) => [
        blockInput('example', ['problem' => '৩ × ৪ = ?', 'steps' => ['৪ + ৪ + ৪'], 'answer' => '১২']),
        ['problem' => '৩ × ৪ = ?', 'steps' => ['৪ + ৪ + ৪'], 'answer' => '১২'], [],
    ]],
    'example without steps or answer' => [fn (array $m) => [
        blockInput('example', ['problem' => '৩ × ৪ = ?', 'steps' => [], 'answer' => null]),
        ['problem' => '৩ × ৪ = ?', 'steps' => [], 'answer' => null], [],
    ]],
    'image with alternative text' => [fn (array $m) => [
        blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => null], null, ['decorative' => false], $m['image']),
        ['alt' => 'চারটি আপেল', 'caption' => null], ['decorative' => false],
    ]],
    'decorative image' => [fn (array $m) => [
        blockInput('image', ['alt' => null, 'caption' => 'শোভা'], null, ['decorative' => true], $m['image']),
        ['alt' => null, 'caption' => 'শোভা'], ['decorative' => true],
    ]],
    'audio' => [fn (array $m) => [
        blockInput('audio', ['transcript' => "প্রথম লাইন\r\nদ্বিতীয় লাইন", 'audio_media_id' => $m['audio']]),
        ['transcript' => "প্রথম লাইন\nদ্বিতীয় লাইন", 'audio_media_id' => $m['audio']], [],
    ]],
    'callout tip' => [fn (array $m) => [blockInput('callout', ['text' => 'মনে রাখো'], null, ['tone' => 'tip']), ['text' => 'মনে রাখো'], ['tone' => 'tip']]],
    'callout remember' => [fn (array $m) => [blockInput('callout', ['text' => 'মনে রাখো'], null, ['tone' => 'remember']), ['text' => 'মনে রাখো'], ['tone' => 'remember']]],
    'callout real life' => [fn (array $m) => [blockInput('callout', ['text' => 'বাজারে'], null, ['tone' => 'real_life']), ['text' => 'বাজারে'], ['tone' => 'real_life']]],
    'callout careful' => [fn (array $m) => [blockInput('callout', ['text' => 'সাবধান'], null, ['tone' => 'careful']), ['text' => 'সাবধান'], ['tone' => 'careful']]],
]);

it('stores a text that is empty after cleaning as null', function () {
    $saved = saveWithExtraBlock($this, $this->author, $this->draft, blockInput('heading', ['text' => "\u{0007}\u{202E}"]))->assertOk();

    expect($saved->json('data.variants.primary.2.translations.bn'))->toBe(['text' => null])
        ->and(lessonProblemCodes($saved->json('data')))->toContain('block_text_missing');
});

it('refuses an invalid block at the path of the field', function (callable $make, string $suffix) {
    $before = ContentBlock::query()->count();

    saveWithExtraBlock($this, $this->author, $this->draft, $make($this->media))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['variants.primary.2'.$suffix]);

    expect(ContentBlock::query()->count())->toBe($before);
})->with([
    // The block itself.
    'unknown type' => [fn (array $m) => blockInput('video', ['text' => 'x']), '.type'],
    'missing type' => [fn (array $m) => array_diff_key(blockInput('heading', ['text' => 'x']), ['type' => true]), '.type'],
    'unknown block key' => [fn (array $m) => [...blockInput('heading', ['text' => 'x']), 'style' => 'big'], '.style'],
    'lineage_id in a block' => [fn (array $m) => [...blockInput('heading', ['text' => 'x']), 'lineage_id' => newUlid()], '.lineage_id'],
    'an id that is not a ULID' => [fn (array $m) => blockInput('heading', ['text' => 'x'], null, [], null, 'block-1'), '.id'],
    'unknown language' => [fn (array $m) => [...blockInput('heading', ['text' => 'x']), 'translations' => ['bn' => ['text' => 'x'], 'en' => null, 'fr' => ['text' => 'x']]], '.translations.fr'],
    'translations as a list' => [fn (array $m) => [...blockInput('heading', ['text' => 'x']), 'translations' => [['text' => 'x']]], '.translations'],
    'a body as a list' => [fn (array $m) => blockInput('heading', ['x']), '.translations.bn'],
    // heading
    'heading settings key' => [fn (array $m) => blockInput('heading', ['text' => 'x'], null, ['level' => 2]), '.settings.level'],
    'heading unknown body key' => [fn (array $m) => blockInput('heading', ['text' => 'x', 'level' => 2]), '.translations.bn.level'],
    'heading over 120' => [fn (array $m) => blockInput('heading', ['text' => str_repeat('ক', 121)]), '.translations.bn.text'],
    'heading not a string' => [fn (array $m) => blockInput('heading', ['text' => 12]), '.translations.bn.text'],
    'heading with an image' => [fn (array $m) => blockInput('heading', ['text' => 'x'], null, [], $m['image']), '.image_media_id'],
    // paragraph
    'paragraph over 20 spans' => [fn (array $m) => blockInput('paragraph', ['spans' => array_fill(0, 21, ['text' => 'ক', 'strong' => false])]), '.translations.bn.spans'],
    'paragraph span over 1000' => [fn (array $m) => blockInput('paragraph', ['spans' => [['text' => str_repeat('ক', 1001), 'strong' => false]]]), '.translations.bn.spans.0.text'],
    'paragraph over 2000 in total' => [fn (array $m) => blockInput('paragraph', ['spans' => array_fill(0, 3, ['text' => str_repeat('ক', 700), 'strong' => false])]), '.translations.bn.spans'],
    'paragraph strong not a boolean' => [fn (array $m) => blockInput('paragraph', ['spans' => [['text' => 'ক', 'strong' => 'yes']]]), '.translations.bn.spans.0.strong'],
    'paragraph span unknown key' => [fn (array $m) => blockInput('paragraph', ['spans' => [['text' => 'ক', 'strong' => false, 'italic' => true]]]), '.translations.bn.spans.0.italic'],
    'paragraph span not an object' => [fn (array $m) => blockInput('paragraph', ['spans' => ['ক']]), '.translations.bn.spans.0'],
    'paragraph spans not a list' => [fn (array $m) => blockInput('paragraph', ['spans' => ['a' => ['text' => 'ক', 'strong' => false]]]), '.translations.bn.spans'],
    // steps
    'steps over 10 items' => [fn (array $m) => blockInput('steps', ['items' => array_fill(0, 11, 'ধাপ')]), '.translations.bn.items'],
    'steps item over 300' => [fn (array $m) => blockInput('steps', ['items' => [str_repeat('ক', 301)]]), '.translations.bn.items.0'],
    'steps item not a string' => [fn (array $m) => blockInput('steps', ['items' => [['ধাপ']]]), '.translations.bn.items.0'],
    'steps items not a list' => [fn (array $m) => blockInput('steps', ['items' => ['a' => 'ধাপ']]), '.translations.bn.items'],
    'steps settings key' => [fn (array $m) => blockInput('steps', ['items' => ['ধাপ']], null, ['numbered' => true]), '.settings.numbered'],
    // example
    'example problem over 500' => [fn (array $m) => blockInput('example', ['problem' => str_repeat('ক', 501), 'steps' => [], 'answer' => null]), '.translations.bn.problem'],
    'example answer over 300' => [fn (array $m) => blockInput('example', ['problem' => 'ক', 'steps' => [], 'answer' => str_repeat('ক', 301)]), '.translations.bn.answer'],
    'example over 10 steps' => [fn (array $m) => blockInput('example', ['problem' => 'ক', 'steps' => array_fill(0, 11, 'ধাপ'), 'answer' => null]), '.translations.bn.steps'],
    'example step over 300' => [fn (array $m) => blockInput('example', ['problem' => 'ক', 'steps' => [str_repeat('ক', 301)], 'answer' => null]), '.translations.bn.steps.0'],
    'example unknown key' => [fn (array $m) => blockInput('example', ['problem' => 'ক', 'steps' => [], 'answer' => null, 'hint' => 'x']), '.translations.bn.hint'],
    // image
    'image without media' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => false]), '.image_media_id'],
    'image media not a ULID' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => false], 'picture.png'), '.image_media_id'],
    'image without the decorative key' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, [], $m['image']), '.settings.decorative'],
    'image decorative not a boolean' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => 1], $m['image']), '.settings.decorative'],
    'decorative image with alternative text' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => true], $m['image']), '.translations.bn.alt'],
    'image alt over 250' => [fn (array $m) => blockInput('image', ['alt' => str_repeat('ক', 251), 'caption' => null], null, ['decorative' => false], $m['image']), '.translations.bn.alt'],
    'image caption over 250' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => str_repeat('ক', 251)], null, ['decorative' => false], $m['image']), '.translations.bn.caption'],
    'image unknown settings key' => [fn (array $m) => blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => false, 'width' => 100], $m['image']), '.settings.width'],
    // audio
    'audio without media' => [fn (array $m) => blockInput('audio', ['transcript' => 'গল্প']), '.translations.bn.audio_media_id'],
    'audio media not a ULID' => [fn (array $m) => blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => 'song.mp3']), '.translations.bn.audio_media_id'],
    'audio transcript over 3000' => [fn (array $m) => blockInput('audio', ['transcript' => str_repeat('ক', 3001), 'audio_media_id' => $m['audio']]), '.translations.bn.transcript'],
    'audio unknown key' => [fn (array $m) => blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => $m['audio'], 'duration' => 3]), '.translations.bn.duration'],
    'audio with a block image' => [fn (array $m) => blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => $m['audio']], null, [], $m['image']), '.image_media_id'],
    // callout
    'callout without a tone' => [fn (array $m) => blockInput('callout', ['text' => 'মনে রাখো']), '.settings.tone'],
    'callout unknown tone' => [fn (array $m) => blockInput('callout', ['text' => 'মনে রাখো'], null, ['tone' => 'warning']), '.settings.tone'],
    'callout over 500' => [fn (array $m) => blockInput('callout', ['text' => str_repeat('ক', 501)], null, ['tone' => 'tip']), '.translations.bn.text'],
    'callout unknown body key' => [fn (array $m) => blockInput('callout', ['text' => 'মনে রাখো', 'icon' => 'x'], null, ['tone' => 'tip']), '.translations.bn.icon'],
]);

it('checks the English body with the same schema', function () {
    saveWithExtraBlock($this, $this->author, $this->draft, blockInput('heading', ['text' => 'গুণ কী'], ['text' => str_repeat('a', 121)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['variants.primary.2.translations.en.text'])
        ->assertJsonMissingValidationErrors(['variants.primary.2.translations.bn.text']);
});

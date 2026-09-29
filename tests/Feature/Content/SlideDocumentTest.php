<?php

/*
| Pre-made slides in the whole-document save and in review (Phase 4, spec
| §5.1, §5.3, §5.4, §5.7, D-185, D-187): the diff by id with moves between
| variants, `slides` absent = unchanged, blocks and slides never mixed in a
| variant, media of the right kind, the limits, the four slide problems,
| English all-or-nothing with per-language visuals, the copy into a new
| version and the audit count.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\ContentSnapshot;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('content_media');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    actAs($this, $this->author);
    $this->draft = lessonDraftVia($this, $this->author, $this->outline);
    $this->image = mediaAssetFor($this->author, MediaKind::Image);
    $this->image2 = mediaAssetFor($this->author, MediaKind::Image);
    $this->audio = mediaAssetFor($this->author, MediaKind::Audio);
    $this->lottie = p4StoredLottie($this->author);
});

/**
 * A stored Lottie medium whose file on the fake disk passes the validator.
 */
function p4StoredLottie(mixed $by): MediaAsset
{
    $asset = lottieMediaFor($by);
    Storage::disk('content_media')->put($asset->storage_path, lottieBytes(lottieDocument()));

    return $asset;
}

/**
 * A document of the draft whose primary variant is a slide deck.
 *
 * @param  array<string, list<array<string, mixed>>>  $slides
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function p4SlideDocument(array $detail, array $slides, array $overrides = []): array
{
    $document = lessonDocument($detail, $overrides);
    $document['variants']['primary'] = $overrides['variants']['primary'] ?? [];
    $document['slides'] = slidesInput($slides);

    return $document;
}

it('saves pre-made slides and answers them in the detail with their media', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, [
        'primary' => [
            slideInput($this->image->id, 'image', ['hold_seconds' => null, 'translations' => ['bn' => ['visual_media_id' => $this->image->id, 'alt' => 'আমের ছবি', 'caption' => '৩ × ৪', 'transcript' => 'তিন সারিতে চারটি করে আম।', 'audio_media_id' => $this->audio->id], 'en' => null]]),
            slideInput($this->lottie->id, 'lottie', ['loop' => true, 'still_frame' => 'first']),
        ],
        'small_steps' => [slideInput($this->image2->id), slideInput($this->image->id)],
    ]))->assertOk()->json('data');
    $primary = $saved['slides']['primary'];

    expect(array_keys($saved['slides']))->toBe(['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'])
        ->and($saved['variants']['primary'])->toBe([])
        ->and(array_keys($primary[0]))->toBe(['id', 'lineage_id', 'position', 'type', 'hold_seconds', 'loop', 'still_frame', 'translations'])
        ->and($primary[0])->toMatchArray(['position' => 1, 'type' => 'image', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null])
        ->and($primary[0]['translations'])->toBe(['bn' => [
            'visual_media_id' => $this->image->id, 'alt' => 'আমের ছবি', 'caption' => '৩ × ৪', 'transcript' => 'তিন সারিতে চারটি করে আম।', 'audio_media_id' => $this->audio->id,
        ], 'en' => null])
        ->and($primary[1])->toMatchArray(['position' => 2, 'type' => 'lottie', 'hold_seconds' => 8, 'loop' => true, 'still_frame' => 'first'])
        ->and(array_column($saved['slides']['small_steps'], 'position'))->toBe([1, 2])
        ->and(array_column($saved['media'], 'id'))->toEqualCanonicalizing([$this->image->id, $this->image2->id, $this->audio->id, $this->lottie->id])
        ->and(collect($saved['media'])->firstWhere('id', $this->lottie->id)['duration_ms'])->toBe(2000)
        ->and(DB::table('content_slide_translations')->where('content_slide_id', $primary[1]['id'])->first(['slide_type', 'visual_media_kind', 'audio_media_kind']))
        ->toEqual((object) ['slide_type' => 'lottie', 'visual_media_kind' => 'lottie', 'audio_media_kind' => null])
        ->and(DB::table('content_slide_translations')->where('content_slide_id', $primary[0]['id'])->value('audio_media_kind'))->toBe('audio')
        ->and(lessonProblemCodes($saved))->not->toContain('primary_variant_empty')
        ->and(lessonProblemCodes($saved))->not->toContain('primary_variant_not_explaining');

    foreach ([...$primary, ...$saved['slides']['small_steps']] as $slide) {
        expect($slide['lineage_id'])->not->toBe($slide['id'])->toMatch('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/');
    }

    $this->getJson(lessonPath($this->draft['id']))->assertOk()->assertJsonPath('data.slides', $saved['slides']);
});

it('applies slides as a diff by id: kept lineages, moves between variants, removals translations first', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, [
        'primary' => [slideInput($this->image->id), slideInput($this->image2->id), slideInput($this->lottie->id, 'lottie')],
    ]))->assertOk()->json('data');
    [$first, $second, $third] = $saved['slides']['primary'];
    $input = slidesFrom($saved);
    $moved = $input['primary'][1];
    $moved['translations']['bn']['alt'] = 'নতুন বর্ণনা';
    $input['primary'] = [$input['primary'][2], $input['primary'][0], slideInput($this->image2->id)];
    $input['simpler_words'] = [$moved];

    $again = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'slides' => $input])->assertOk()->json('data');

    expect(array_column($again['slides']['primary'], 'id'))->toHaveCount(3)
        ->and(array_slice(array_column($again['slides']['primary'], 'lineage_id'), 0, 2))->toBe([$third['lineage_id'], $first['lineage_id']])
        ->and($again['slides']['primary'][2]['lineage_id'])->not->toBeIn([$first['lineage_id'], $second['lineage_id'], $third['lineage_id']])
        ->and(array_column($again['slides']['primary'], 'position'))->toBe([1, 2, 3])
        ->and($again['slides']['simpler_words'][0]['id'])->toBe($second['id'])
        ->and($again['slides']['simpler_words'][0]['lineage_id'])->toBe($second['lineage_id'])
        ->and($again['slides']['simpler_words'][0]['translations']['bn']['alt'])->toBe('নতুন বর্ণনা');

    // Removing a slide deletes its translations first.
    $cleared = slidesFrom($again);
    array_pop($cleared['primary']);
    $removed = $again['slides']['primary'][2]['id'];
    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($again), 'slides' => $cleared])->assertOk();

    expect(DB::table('content_slides')->where('id', $removed)->exists())->toBeFalse()
        ->and(DB::table('content_slide_translations')->where('content_slide_id', $removed)->exists())->toBeFalse();
});

it('keeps the slides when the key is absent', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id)]]))->assertOk()->json('data');

    $kept = saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect($kept['slides'])->toBe($saved['slides']);

    // An empty variant list removes that variant's slides.
    $empty = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($kept), 'slides' => slidesInput()])->assertOk()->json('data');

    expect($empty['slides']['primary'])->toBe([])
        ->and(DB::table('content_slides')->count())->toBe(0)
        ->and(DB::table('content_slide_translations')->count())->toBe(0);
});

it('never mixes blocks and slides in one variant', function () {
    // In one document.
    $document = lessonDocument($this->draft);
    $document['slides'] = slidesInput(['primary' => [slideInput($this->image->id)]]);

    saveLessonVia($this, $this->draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary' => __('content.validation.variant_mixed')]);

    // Against stored slides when the key is absent.
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id)]]))->assertOk()->json('data');
    $blocks = lessonDocumentFrom($saved);
    $blocks['variants']['primary'] = [blockInput('paragraph', ['spans' => [['text' => 'লেখা', 'strong' => false]]])];

    saveLessonVia($this, $saved['id'], $blocks)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['variants.primary' => __('content.validation.variant_mixed')]);

    // Moving the variant from slides to blocks in one save is fine.
    $switched = saveLessonVia($this, $saved['id'], [...$blocks, 'slides' => slidesInput()])->assertOk()->json('data');

    expect($switched['slides']['primary'])->toBe([])
        ->and($switched['variants']['primary'])->toHaveCount(1);
});

it('refuses to change the type of a kept slide and foreign slide ids', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id)]]))->assertOk()->json('data');
    $input = slidesFrom($saved);
    $input['primary'][0] = [...$input['primary'][0], 'type' => 'lottie', 'still_frame' => 'last', 'translations' => ['bn' => [...$input['primary'][0]['translations']['bn'], 'visual_media_id' => $this->lottie->id], 'en' => null]];
    $input['drawing'] = [[...slideInput($this->image->id), 'id' => newUlid()]];

    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'slides' => $input])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.type' => __('content.validation.slide_type_changed'), 'slides.drawing.0.id']);

    expect(DB::table('content_slides')->value('type'))->toBe('image');
});

it('refuses slide media that is missing, not stored or of the wrong kind', function (callable $slide, string $field, string $which) {
    $uploading = mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading]);
    $ids = ['image' => $this->image->id, 'audio' => $this->audio->id, 'lottie' => $this->lottie->id, 'uploading' => $uploading->id, 'missing' => newUlid()];

    saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['drawing' => [slideInput($this->image2->id), $slide($ids)]]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'media.unavailable')
        ->assertJsonPath('media_id', $ids[$which])
        ->assertJsonPath('field', $field);

    expect(DB::table('content_slides')->count())->toBe(0);
})->with([
    'a missing picture' => [fn (array $ids) => slideInput($ids['missing']), 'slides.drawing.1.translations.bn.visual_media_id', 'missing'],
    'a picture still uploading' => [fn (array $ids) => slideInput($ids['uploading']), 'slides.drawing.1.translations.bn.visual_media_id', 'uploading'],
    'an audio as a picture' => [fn (array $ids) => slideInput($ids['audio']), 'slides.drawing.1.translations.bn.visual_media_id', 'audio'],
    'a Lottie on a picture slide' => [fn (array $ids) => slideInput($ids['lottie']), 'slides.drawing.1.translations.bn.visual_media_id', 'lottie'],
    'a picture on a Lottie slide' => [fn (array $ids) => slideInput($ids['image'], 'lottie'), 'slides.drawing.1.translations.bn.visual_media_id', 'image'],
    'a picture as narration' => [fn (array $ids) => slideInput($ids['image'], 'image', ['translations' => ['bn' => ['visual_media_id' => $ids['image'], 'alt' => 'ছবি', 'caption' => null, 'transcript' => 'লেখা', 'audio_media_id' => $ids['lottie']], 'en' => null]]), 'slides.drawing.1.translations.bn.audio_media_id', 'lottie'],
    'an English visual that is missing' => [fn (array $ids) => slideInput($ids['image'], 'image', ['translations' => ['bn' => ['visual_media_id' => $ids['image'], 'alt' => 'ছবি', 'caption' => null, 'transcript' => null, 'audio_media_id' => null], 'en' => ['visual_media_id' => $ids['missing'], 'alt' => 'Picture', 'caption' => null, 'transcript' => null, 'audio_media_id' => null]]]), 'slides.drawing.1.translations.en.visual_media_id', 'missing'],
]);

it('refuses invalid slides at their paths', function (callable $slide, string $path, ?string $message = null) {
    $response = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['real_life' => [$slide($this->image->id, $this->lottie->id)]]))->assertUnprocessable();

    $message === null ? $response->assertJsonValidationErrors([$path]) : $response->assertJsonValidationErrors([$path => __($message)]);
})->with([
    'a transcript without narration' => [fn (string $i) => slideInput($i, 'image', ['translations' => ['bn' => ['visual_media_id' => $i, 'alt' => 'ছবি', 'caption' => null, 'transcript' => 'লেখা', 'audio_media_id' => null], 'en' => null]]), 'slides.real_life.0.translations.bn.transcript', 'content.validation.slide_transcript_without_audio'],
    'a loop on a picture' => [fn (string $i) => slideInput($i, 'image', ['loop' => true]), 'slides.real_life.0.loop', 'content.validation.slide_lottie_only'],
    'a still frame on a picture' => [fn (string $i) => slideInput($i, 'image', ['still_frame' => 'first']), 'slides.real_life.0.still_frame', 'content.validation.slide_lottie_only'],
    'a Lottie without a still frame' => [fn (string $i, string $l) => slideInput($l, 'lottie', ['still_frame' => null]), 'slides.real_life.0.still_frame'],
    'an unknown still frame' => [fn (string $i, string $l) => slideInput($l, 'lottie', ['still_frame' => 'middle']), 'slides.real_life.0.still_frame'],
    'a hold of 2 seconds' => [fn (string $i) => slideInput($i, 'image', ['hold_seconds' => 2]), 'slides.real_life.0.hold_seconds'],
    'a hold of 61 seconds' => [fn (string $i) => slideInput($i, 'image', ['hold_seconds' => 61]), 'slides.real_life.0.hold_seconds'],
    'a hold that is not whole' => [fn (string $i) => slideInput($i, 'image', ['hold_seconds' => 4.5]), 'slides.real_life.0.hold_seconds'],
    'an unknown type' => [fn (string $i) => slideInput($i, 'video'), 'slides.real_life.0.type'],
    'a visual missing' => [fn (string $i) => slideInput($i, 'image', ['translations' => ['bn' => ['visual_media_id' => null, 'alt' => 'ছবি', 'caption' => null, 'transcript' => null, 'audio_media_id' => null], 'en' => null]]), 'slides.real_life.0.translations.bn.visual_media_id'],
    'an alt text of 601 characters' => [fn (string $i) => slideInput($i, 'image', ['translations' => ['bn' => ['visual_media_id' => $i, 'alt' => str_repeat('ক', 601), 'caption' => null, 'transcript' => null, 'audio_media_id' => null], 'en' => null]]), 'slides.real_life.0.translations.bn.alt'],
    'a caption of 251 characters' => [fn (string $i) => slideInput($i, 'image', ['translations' => ['bn' => ['visual_media_id' => $i, 'alt' => 'ছবি', 'caption' => str_repeat('ক', 251), 'transcript' => null, 'audio_media_id' => null], 'en' => null]]), 'slides.real_life.0.translations.bn.caption'],
    'a lineage' => [fn (string $i) => slideInput($i, 'image', ['lineage_id' => newUlid()]), 'slides.real_life.0.lineage_id'],
    'a visual kind' => [fn (string $i) => slideInput($i, 'image', ['translations' => ['bn' => ['visual_media_id' => $i, 'visual_media_kind' => 'image', 'alt' => 'ছবি', 'caption' => null, 'transcript' => null, 'audio_media_id' => null], 'en' => null]]), 'slides.real_life.0.translations.bn.visual_media_kind'],
    'an unknown key' => [fn (string $i) => slideInput($i, 'image', ['speed' => 2]), 'slides.real_life.0.speed', 'content.validation.unknown_key'],
]);

it('requires all five variant keys and deletes nothing when one is missing', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id)]]))->assertOk()->json('data');
    $slides = slidesInput();
    unset($slides['drawing']);

    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'slides' => $slides])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.drawing']);

    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'slides' => [...slidesInput(), 'bonus' => []]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides']);

    expect(DB::table('content_slides')->count())->toBe(1);
});

it('applies the limits of 30 slides per variant and 60 per version', function () {
    $many = fn (int $count): array => array_map(fn (): array => slideInput($this->image->id), range(1, $count));

    saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['drawing' => $many(31)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.drawing']);

    saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['drawing' => $many(30), 'real_life' => $many(30), 'small_steps' => $many(1)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides' => __('validation.max.array', ['attribute' => __('content.fields.slides'), 'max' => 60])]);

    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['drawing' => $many(30), 'real_life' => $many(30)]))->assertOk()->json('data');

    expect($saved['slides']['drawing'])->toHaveCount(30)
        ->and(DB::table('content_slides')->count())->toBe(60);
});

it('reports the slide problems and English all-or-nothing for slides', function () {
    $narrated = fn (string $locale, ?string $transcript, ?string $alt = 'ছবি'): array => ['visual_media_id' => $this->image->id, 'alt' => $alt, 'caption' => null, 'transcript' => $transcript, 'audio_media_id' => $this->audio->id];
    $plain = fn (?string $alt): array => ['visual_media_id' => $this->image->id, 'alt' => $alt, 'caption' => null, 'transcript' => null, 'audio_media_id' => null];
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [
        slideInput($this->image->id, 'image', ['translations' => ['bn' => $plain(null), 'en' => null]]),
        slideInput($this->image->id, 'image', ['hold_seconds' => null, 'translations' => ['bn' => $plain('ছবি'), 'en' => null]]),
        slideInput($this->image->id, 'image', ['hold_seconds' => null, 'translations' => ['bn' => $narrated('bn', null), 'en' => null]]),
        slideInput($this->image->id, 'image', ['translations' => ['bn' => $plain('ছবি'), 'en' => $plain('Picture')]]),
        slideInput($this->image->id, 'image', ['translations' => ['bn' => $narrated('bn', 'লেখা'), 'en' => $plain('Picture')]]),
        slideInput($this->image->id, 'image', ['translations' => ['bn' => null, 'en' => $plain('Picture')]]),
    ]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]))->assertOk()->json('data');
    $ids = array_column($saved['slides']['primary'], 'id');
    $slideProblems = array_values(array_filter($saved['problems'], fn (array $problem): bool => isset($problem['slide_id'])));
    $expected = [
        ['code' => 'slide_hold_missing', 'variant' => 'primary', 'slide_id' => $ids[1]],
        ['code' => 'slide_alt_missing', 'variant' => 'primary', 'slide_id' => $ids[0], 'locale' => 'bn'],
        ['code' => 'english_incomplete', 'slide_id' => $ids[0], 'variant' => 'primary'],
        ['code' => 'english_incomplete', 'slide_id' => $ids[1], 'variant' => 'primary'],
        ['code' => 'slide_transcript_missing', 'variant' => 'primary', 'slide_id' => $ids[2], 'locale' => 'bn'],
        ['code' => 'english_incomplete', 'slide_id' => $ids[2], 'variant' => 'primary'],
        ['code' => 'slide_audio_missing', 'variant' => 'primary', 'slide_id' => $ids[4], 'locale' => 'en'],
        ['code' => 'slide_alt_missing', 'variant' => 'primary', 'slide_id' => $ids[5], 'locale' => 'bn'],
    ];

    expect(p4Sorted($slideProblems))->toEqualCanonicalizing(p4Sorted($expected));
});

/**
 * @param  list<array<string, mixed>>  $problems
 * @return list<array<string, mixed>>
 */
function p4Sorted(array $problems): array
{
    return array_map(function (array $problem): array {
        ksort($problem);

        return $problem;
    }, $problems);
}

it('accepts an English row that reuses the Bangla visual, with narration in both languages', function () {
    $row = fn (string $alt, string $transcript): array => ['visual_media_id' => $this->image->id, 'alt' => $alt, 'caption' => null, 'transcript' => $transcript, 'audio_media_id' => $this->audio->id];
    $document = p4SlideDocument($this->draft, ['primary' => [
        slideInput($this->image->id, 'image', ['hold_seconds' => null, 'translations' => ['bn' => $row('আমের ছবি', 'তিন সারি আম।'), 'en' => $row('Mangoes', 'Three rows of mangoes.')]]),
    ]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);

    $saved = saveLessonVia($this, $this->draft['id'], $document)->assertOk()->json('data');

    expect($saved['problems'])->toBe([]);

    $this->getJson(lessonPath($this->draft['id'], 'preview').'?locale=en')->assertOk()->assertJsonPath('data.locale', 'en');
});

it('applies the per-variant deck rules to slide variants', function () {
    // A small-steps deck needs two slides.
    $one = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id)], 'small_steps' => [slideInput($this->image->id)]]))->assertOk()->json('data');

    expect($one['problems'])->toBe([['code' => 'variant_requirement_unmet', 'variant' => 'small_steps']]);

    // A refresher has a primary deck only, of at most 12 slides.
    $refresher = lessonDraftVia($this, $this->author, $this->outline, ['kind' => 'refresher', 'curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $many = array_map(fn (): array => slideInput($this->image->id), range(1, 13));
    $outside = saveLessonVia($this, $refresher['id'], p4SlideDocument($refresher, ['primary' => [slideInput($this->image->id)], 'drawing' => [slideInput($this->image->id)]], ['estimated_minutes' => 3]))->assertOk()->json('data');
    $long = saveLessonVia($this, $refresher['id'], [...p4SlideDocument($refresher, ['primary' => $many], ['estimated_minutes' => 3]), 'version' => $outside['version']])->assertOk()->json('data');

    expect(lessonProblemCodes($outside))->toBe(['refresher_variants_not_allowed'])
        ->and(lessonProblemCodes($long))->toBe(['refresher_too_long']);
});

it('publishes a slide lesson, locking its slide media, and copies slides into a new version', function () {
    $document = p4SlideDocument(['version' => 1, 'topic' => ['id' => $this->outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $this->outline['concepts']['first']->id]]], [
        'primary' => [slideInput($this->image->id), slideInput($this->lottie->id, 'lottie')],
        'simpler_words' => [slideInput($this->image2->id)],
    ]);
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, $document);
    $version = ContentVersion::query()->findOrFail($published['id']);

    expect(ContentSnapshot::mediaIds(ContentSnapshot::load($version)))->toEqualCanonicalizing([$this->image->id, $this->lottie->id, $this->image2->id])
        ->and($published['status'])->toBe('published');

    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions")->assertCreated()->json('data');
    $shape = fn (array $slides): array => array_map(fn (array $variant): array => array_map(fn (array $slide): array => [
        $slide['lineage_id'], $slide['position'], $slide['type'], $slide['hold_seconds'], $slide['loop'], $slide['still_frame'], $slide['translations'],
    ], $variant), $slides);

    expect($shape($next['slides']))->toBe($shape($published['slides']))
        ->and(array_intersect(array_column($next['slides']['primary'], 'id'), array_column($published['slides']['primary'], 'id')))->toBe([])
        ->and(DB::table('content_slides')->where('content_version_id', $published['id'])->count())->toBe(3);
});

it('audits the number of slides after the save, also when the key is absent', function () {
    $saved = saveLessonVia($this, $this->draft['id'], p4SlideDocument($this->draft, ['primary' => [slideInput($this->image->id), slideInput($this->image2->id)]]))->assertOk()->json('data');
    saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk();

    expect(AuditLog::query()->where('event', 'content_version.saved')->where('subject_id', $saved['id'])->orderBy('id')->get()->pluck('properties.slide_count')->all())->toBe([2, 2]);
});

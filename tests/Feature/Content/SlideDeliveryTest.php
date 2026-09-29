<?php

/*
| Decks in delivery (Phase 4, spec §5.5, §5.8, §8.5, §9.3, D-186, D-198):
| every delivered variant carries its deck; block variants keep their
| blocks and get a generated deck, slide variants deliver `blocks: []` and
| their slides in the resolved language; media URLs come from each caller
| (Studio preview, institute library, instructor library), every delivered
| medium carries duration_ms, a non-looping Lottie holds for its length,
| the library media routes stream slide media, and slide variants count in
| the variant lists.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Http\Resources\ContentPresenter;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    Storage::fake('content_media');

    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);

    [$this->institute, $this->admin] = readyInstitute();
    $this->session = academicSessionFor($this->institute, $this->admin, ['status' => AcademicSessionStatus::Active]);
    $this->class = sessionClassFor($this->session, $this->admin);
    $this->section = sectionFor($this->class, $this->admin);
    $this->maths = classSubjectFor($this->class, $this->admin, 'mathematics');
    [$this->teacher, $this->teacherMembership] = instructorMember($this->institute);
    $this->assignment = assignmentFor($this->section, $this->maths, $this->teacherMembership, $this->admin, ['status' => InstructorAssignmentStatus::Active]);

    $this->image = p4DeliveryMedia($this->author, MediaKind::Image);
    $this->imageEn = p4DeliveryMedia($this->author, MediaKind::Image);
    $this->audio = p4DeliveryMedia($this->author, MediaKind::Audio);
    $this->lottie = p4DeliveryMedia($this->author, MediaKind::Lottie, 300);
    $this->unrelated = p4DeliveryMedia($this->author, MediaKind::Image);
});

/**
 * A stored medium with its file on the fake disk; a Lottie of `$frames`
 * frames at 30 fps whose row records the same length.
 */
function p4DeliveryMedia(mixed $by, MediaKind $kind, int $frames = 60): MediaAsset
{
    if ($kind === MediaKind::Lottie) {
        $asset = lottieMediaFor($by, ['duration_ms' => (int) round($frames / 30 * 1000)]);
        Storage::disk('content_media')->put($asset->storage_path, lottieBytes(lottieDocument(['op' => $frames])));

        return $asset;
    }

    $asset = mediaAssetFor($by, $kind);
    Storage::disk('content_media')->put($asset->storage_path, $kind === MediaKind::Image ? 'webp-bytes' : 'mp3-bytes');

    return $asset;
}

/**
 * A bilingual lesson whose primary variant has blocks (heading, paragraph,
 * image, audio) and whose simpler-words variant is a pre-made deck: a
 * narrated picture (English with its own picture) and a Lottie.
 *
 * @param  array<string, mixed>  $detail
 * @param  array<string, mixed>  $lottie  overrides of the Lottie slide
 * @return array<string, mixed>
 */
function p4DeckDocument(mixed $test, array $detail, array $lottie = []): array
{
    $document = lessonDocument($detail, [
        'title' => ['bn' => 'গুণের পাঠ', 'en' => 'Multiplication'],
        'variants' => [
            'primary' => [
                blockInput('heading', ['text' => 'গুণ কী'], ['text' => 'What is multiplication']),
                blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]], ['spans' => [['text' => 'Repeated addition', 'strong' => false]]]),
                blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => 'আপেল'], ['alt' => 'Four apples', 'caption' => null], ['decorative' => false], $test->image->id),
                blockInput('audio', ['transcript' => 'গুণের গল্প', 'audio_media_id' => $test->audio->id], ['transcript' => 'A story', 'audio_media_id' => $test->audio->id]),
            ],
            'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => [],
        ],
    ]);
    $document['slides'] = slidesInput(['simpler_words' => [
        slideInput($test->image->id, 'image', ['hold_seconds' => null, 'translations' => [
            'bn' => ['visual_media_id' => $test->image->id, 'alt' => 'তিন সারিতে চারটি করে আম', 'caption' => '৩ × ৪', 'transcript' => 'তিন সারিতে চারটি করে আম।', 'audio_media_id' => $test->audio->id],
            'en' => ['visual_media_id' => $test->imageEn->id, 'alt' => 'Three rows of four mangoes', 'caption' => '3 × 4', 'transcript' => 'Three rows of four mangoes.', 'audio_media_id' => $test->audio->id],
        ]]),
        slideInput($test->lottie->id, 'lottie', ['hold_seconds' => 4, 'loop' => false, 'still_frame' => 'last', 'translations' => [
            'bn' => ['visual_media_id' => $test->lottie->id, 'alt' => 'আমগুলো গোনা হচ্ছে', 'caption' => null, 'transcript' => null, 'audio_media_id' => null],
            'en' => ['visual_media_id' => $test->lottie->id, 'alt' => 'Counting the mangoes', 'caption' => null, 'transcript' => null, 'audio_media_id' => null],
        ], ...$lottie]),
    ]]);

    return $document;
}

/**
 * The DeliveredMedia of an asset with a URL.
 *
 * @return array<string, mixed>
 */
function p4Delivered(MediaAsset $asset, string $url): array
{
    return [
        'id' => $asset->id, 'kind' => $asset->kind->value, 'mime_type' => $asset->mime_type, 'size_bytes' => $asset->size_bytes,
        'width' => $asset->width, 'height' => $asset->height, 'duration_ms' => $asset->duration_ms, 'url' => $url,
    ];
}

/**
 * Publishes the deck lesson and answers its published detail.
 *
 * @param  array<string, mixed>  $lottie
 * @return array<string, mixed>
 */
function p4PublishDeckLesson(mixed $test, array $lottie = []): array
{
    $detail = ['version' => 1, 'topic' => ['id' => $test->outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $test->outline['concepts']['first']->id]]];

    return publishedLessonVia($test, $test->author, $test->reviewer, $test->outline, p4DeckDocument($test, $detail, $lottie));
}

it('delivers block variants with a generated deck and slide variants with their slides in the preview', function () {
    $published = p4PublishDeckLesson($this);
    $blocks = $published['variants']['primary'];
    [$picture, $animation] = $published['slides']['simpler_words'];
    $studio = fn (MediaAsset $asset): string => "/api/v1/admin/media/{$asset->id}/file";

    $bangla = $this->getJson(lessonPath($published['id'], 'preview').'?locale=bn')->assertOk()->json('data');

    expect(array_column($bangla['variants'], 'variant'))->toBe(['primary', 'simpler_words'])
        ->and(array_keys($bangla['variants'][0]))->toBe(['variant', 'blocks', 'deck'])
        ->and($bangla['variants'][0]['blocks'])->toHaveCount(4)
        ->and($bangla['variants'][0]['deck'])->toBe(['source' => 'blocks', 'slides' => [[
            'kind' => 'blocks', 'index' => 1, 'key' => $blocks[0]['lineage_id'], 'hold_ms' => 14000,
            'block_lineage_ids' => [$blocks[0]['lineage_id'], $blocks[1]['lineage_id'], $blocks[2]['lineage_id']],
            'narration_lineage_id' => $blocks[3]['lineage_id'],
        ]]])
        ->and($bangla['variants'][1]['blocks'])->toBe([])
        ->and($bangla['variants'][1]['deck'])->toBe(['source' => 'slides', 'slides' => [
            [
                'kind' => 'image', 'index' => 1, 'key' => $picture['lineage_id'], 'hold_ms' => 0,
                'alt' => 'তিন সারিতে চারটি করে আম', 'caption' => '৩ × ৪', 'transcript' => 'তিন সারিতে চারটি করে আম।',
                'visual' => p4Delivered($this->image, $studio($this->image)), 'narration' => p4Delivered($this->audio, $studio($this->audio)),
            ],
            [
                'kind' => 'lottie', 'index' => 2, 'key' => $animation['lineage_id'], 'hold_ms' => 10000,
                'alt' => 'আমগুলো গোনা হচ্ছে', 'caption' => null, 'transcript' => null,
                'visual' => p4Delivered($this->lottie, $studio($this->lottie)), 'narration' => null, 'loop' => false, 'still_frame' => 'last',
            ],
        ]])
        // Every delivered medium carries duration_ms (null except Lottie).
        ->and($bangla['variants'][0]['blocks'][2]['media']['duration_ms'])->toBeNull()
        ->and($bangla['variants'][1]['deck']['slides'][1]['visual']['duration_ms'])->toBe(10000);

    // A generated slide repeats no text.
    expect(json_encode($bangla['variants'][0]['deck'], JSON_UNESCAPED_UNICODE))->not->toContain('গুণ');

    $english = $this->getJson(lessonPath($published['id'], 'preview').'?locale=en')->assertOk()->json('data');

    expect($english['locale'])->toBe('en')
        ->and($english['variants'][1]['deck']['slides'][0])->toMatchArray([
            'alt' => 'Three rows of four mangoes', 'caption' => '3 × 4', 'visual' => p4Delivered($this->imageEn, $studio($this->imageEn)),
        ])
        ->and($english['variants'][0]['deck']['slides'][0]['block_lineage_ids'])->toBe($bangla['variants'][0]['deck']['slides'][0]['block_lineage_ids'])
        ->and($english['variants'][0]['deck']['slides'][0]['hold_ms'])->toBe(16000);
});

it('keeps the animation hold for a looping Lottie', function () {
    $published = p4PublishDeckLesson($this, ['loop' => true]);

    $slide = $this->getJson(lessonPath($published['id'], 'preview'))->assertOk()->json('data.variants.1.deck.slides.1');

    expect($slide['hold_ms'])->toBe(4000)
        ->and($slide['loop'])->toBeTrue();
});

it('omits a slide without a row in the resolved language from an incomplete draft preview', function () {
    actAs($this, $this->author);
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $document['variants']['primary'] = [];
    $document['slides'] = slidesInput(['primary' => [
        slideInput($this->image->id, 'image', ['translations' => ['bn' => null, 'en' => ['visual_media_id' => $this->image->id, 'alt' => 'Picture', 'caption' => null, 'transcript' => null, 'audio_media_id' => null]]]),
        slideInput($this->imageEn->id),
    ]]);
    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    $preview = $this->getJson(lessonPath($draft['id'], 'preview').'?locale=en')->assertOk()->json('data');

    expect($preview['locale'])->toBe('bn')
        ->and($preview['variants'])->toHaveCount(1)
        ->and($preview['variants'][0]['blocks'])->toBe([])
        ->and($preview['variants'][0]['deck']['source'])->toBe('slides')
        ->and(array_column($preview['variants'][0]['deck']['slides'], 'key'))->toBe([$saved['slides']['primary'][1]['lineage_id']])
        ->and($preview['variants'][0]['deck']['slides'][0]['index'])->toBe(1);
});

it('delivers decks in both library lessons with their media URLs and streams slide media', function () {
    $published = p4PublishDeckLesson($this);
    $content = $published['content_id'];
    $adminMedia = fn (MediaAsset $asset) => "/api/v1/institutes/{$this->institute->id}/content-library/class-subjects/{$this->maths->id}/lessons/{$content}/media/{$asset->id}";
    $teacherMedia = fn (MediaAsset $asset) => "/api/v1/institutes/{$this->institute->id}/my-classes/{$this->assignment->id}/lessons/{$content}/media/{$asset->id}";
    $keys = ['content_id', 'version_id', 'version_number', 'document_sha256', 'kind', 'anchor', 'locale', 'available_locales', 'title', 'summary', 'estimated_minutes', 'published_at', 'textbook', 'concepts', 'variants'];

    actAs($this, $this->admin);
    $library = $this->getJson(institutePath($this->institute, "/content-library/class-subjects/{$this->maths->id}/lessons/{$content}"))
        ->assertOk()
        ->assertExactJsonStructure(['data' => $keys])
        ->json('data');
    $deck = $library['variants'][1]['deck'];

    expect($deck['source'])->toBe('slides')
        ->and($deck['slides'][0]['visual']['url'])->toBe($adminMedia($this->image))
        ->and($deck['slides'][0]['narration']['url'])->toBe($adminMedia($this->audio))
        ->and($deck['slides'][1]['visual']['url'])->toBe($adminMedia($this->lottie))
        ->and($library['variants'][0]['deck']['source'])->toBe('blocks')
        ->and(array_key_exists('check_questions', $library))->toBeFalse();

    $this->get($adminMedia($this->lottie))->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get($adminMedia($this->image))->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get($adminMedia($this->unrelated))->assertNotFound();

    // The English picture of a slide belongs to the version too.
    $this->get($adminMedia($this->imageEn))->assertOk();

    actAs($this, $this->teacher);
    $mine = $this->getJson(institutePath($this->institute, "/my-classes/{$this->assignment->id}/lessons/{$content}"))
        ->assertOk()
        ->assertExactJsonStructure(['data' => $keys])
        ->json('data');

    expect($mine['variants'][1]['deck']['slides'][1]['visual']['url'])->toBe($teacherMedia($this->lottie))
        ->and($mine['variants'][1]['deck']['slides'][1]['visual']['duration_ms'])->toBe(10000);

    $this->get($teacherMedia($this->lottie))->assertOk()->assertHeader('Content-Type', 'application/json');
    $this->get($teacherMedia($this->unrelated))->assertNotFound();
});

it('counts slide variants in the variant lists', function () {
    $published = p4PublishDeckLesson($this);

    $missing = newUlid();

    expect(ContentPresenter::variants($published['id']))->toBe(['primary', 'simpler_words'])
        ->and(ContentPresenter::variantsOf([$published['id'], $missing]))->toBe([$published['id'] => ['primary', 'simpler_words'], $missing => []]);

    actAs($this, $this->admin);
    $tree = $this->getJson(institutePath($this->institute, "/content-library/class-subjects/{$this->maths->id}"))->assertOk()->json('data.curriculum');

    expect($tree['chapters'][0]['topics'][0]['lessons'][0]['variants'])->toBe(['primary', 'simpler_words']);

    actAs($this, $this->author);
    $row = collect($this->getJson('/api/v1/admin/contents')->assertOk()->json('data'))->firstWhere('id', $published['content_id']);

    expect($row['published']['variants'])->toBe(['primary', 'simpler_words']);
});

it('delivers a Phase 3 lesson as before, plus generated decks', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);

    $preview = $this->getJson(lessonPath($published['id'], 'preview'))->assertOk()->json('data');
    $blocks = $published['variants']['primary'];

    expect($preview['variants'])->toBe([[
        'variant' => 'primary',
        'blocks' => [
            ['id' => $blocks[0]['id'], 'lineage_id' => $blocks[0]['lineage_id'], 'type' => 'heading', 'text' => 'গুণ কী'],
            ['id' => $blocks[1]['id'], 'lineage_id' => $blocks[1]['lineage_id'], 'type' => 'paragraph', 'spans' => [['text' => 'গুণ মানে ', 'strong' => false], ['text' => 'বারবার যোগ', 'strong' => true]]],
        ],
        'deck' => ['source' => 'blocks', 'slides' => [[
            'kind' => 'blocks', 'index' => 1, 'key' => $blocks[0]['lineage_id'], 'hold_ms' => 10000,
            'block_lineage_ids' => [$blocks[0]['lineage_id'], $blocks[1]['lineage_id']], 'narration_lineage_id' => null,
        ]]],
    ]])
        ->and($preview['check_questions'])->toBe([])
        ->and($published['slides'])->toBe(['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []]);
});

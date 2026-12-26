<?php

/*
| Interactive scene slides in the learner API (owner decision O-16,
| docs/interactive-slides.md, D-198): a stored scene is delivered to a
| student's run as one slide `{kind: 'scene', alt, scene}` whose `media` map
| points every picture at the run's own media route, and the run streams
| every picture of the scene (not only its poster) while the picture belongs
| to the run's pinned version, and nothing else. A scene is as long as the slides
| it plays for the minimum reading time of a question-less lesson, and the
| media closure of a published version is remembered by version and hash while
| every per-request decision (the run, the withdrawal, the stored file) is not.
*/

require_once __DIR__.'/LearnerHelpers.php';
require_once __DIR__.'/../../Helpers/Scene.php';

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Slides\SceneValidator;
use App\Modules\Content\Support\ContentSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * A stored image with its file on the fake content-media disk.
 */
function o15StoredImage(array $world): MediaAsset
{
    $asset = mediaAssetFor($world['author'], MediaKind::Image);
    Storage::disk('content_media')->put($asset->storage_path, 'webp-bytes');

    return $asset;
}

/**
 * The stored scene row the Studio save would write: the validated scene as JSON, the start slide's base picture
 * and alt text on the row, in the variant `$variant`.
 *
 * @param  array<string, mixed>  $scene
 */
function o15StoreScene(array $world, array $scene, string $variant = 'real_life'): void
{
    $clean = (array) SceneValidator::validate($scene)->scene;

    slideFor($world['version'], MediaAsset::query()->findOrFail(SceneValidator::posterOf($clean)), $variant, 1, [
        'type' => 'scene', 'hold_seconds' => null,
    ], [
        'slide_type' => 'scene', 'alt' => SceneValidator::altOf($clean), 'scene' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

beforeEach(function () {
    Storage::fake('content_media');
    $this->world = p4World();
    $this->pictures = array_map(fn (): MediaAsset => o15StoredImage($this->world), range(1, 4));
    $this->ids = array_map(fn (MediaAsset $asset): string => $asset->id, $this->pictures);
    $this->scene = sceneFixture($this->ids);
    o15StoreScene($this->world, $this->scene);

    $this->run = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
});

it('delivers a scene to the learner as one slide, its pictures on the run media route', function () {
    $base = '/api/v1/institutes/'.$this->world['institute']->id.'/learning/runs/'.$this->run.'/media/';
    $slides = p4Confuse($this, $this->world, $this->run, 'primary')->assertOk()
        ->assertJsonPath('data.variant.variant', 'real_life')
        ->assertJsonPath('data.variant.deck.source', 'slides')
        ->assertJsonPath('data.variant.blocks', [])
        ->json('data.variant.deck.slides');

    expect($slides)->toHaveCount(1)
        ->and(array_keys($slides[0]))->toBe(['kind', 'index', 'key', 'hold_ms', 'alt', 'scene'])
        ->and($slides[0])->toMatchArray(['kind' => 'scene', 'index' => 1, 'hold_ms' => 0, 'alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?'])
        ->and(Arr::except($slides[0]['scene'], 'media'))->toEqual($this->scene)
        ->and(array_keys($slides[0]['scene']['media']))->toEqualCanonicalizing($this->ids);

    foreach ($this->pictures as $asset) {
        expect($slides[0]['scene']['media'][$asset->id])->toBe([
            'id' => $asset->id, 'kind' => 'image', 'mime_type' => $asset->mime_type, 'size_bytes' => $asset->size_bytes,
            'width' => $asset->width, 'height' => $asset->height, 'duration_ms' => $asset->duration_ms, 'url' => $base.$asset->id,
        ]);
    }

    // The run answers with the same deck once the variant has been asked for.
    $shown = p4ShowRun($this, $this->world, $this->run)->assertOk()->json('data.lesson.variants');

    expect($shown)->toHaveCount(2)
        ->and($shown[1]['deck']['slides'][0]['scene']['media'])->toBe($slides[0]['scene']['media']);
});

it('streams every picture of the scene, the layers and not only the poster, with the stream headers', function () {
    foreach ($this->pictures as $asset) {
        $response = p4Media($this, $this->world, $this->run, $asset->id)->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('image/webp')
            ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-cache')
            ->and($response->headers->get('ETag'))->toBe('"'.$asset->sha256.'"')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    }

    p4Media($this, $this->world, $this->run, strtoupper($this->ids[1]))->assertOk();
});

it('streams a picture the player asks for again after "Try again" (a ?try=N address) exactly like the plain one', function () {
    $asset = $this->pictures[0];
    $plain = p4Media($this, $this->world, $this->run, $asset->id)->assertOk();

    foreach ([1, 2] as $try) {
        $again = $this->get(p4Path($this->world, "/runs/{$this->run}/media/{$asset->id}?try={$try}"))->assertOk();

        expect($again->headers->get('Content-Type'))->toBe($plain->headers->get('Content-Type'))
            ->and($again->headers->get('ETag'))->toBe($plain->headers->get('ETag'))
            ->and($again->headers->get('Cache-Control'))->toBe($plain->headers->get('Cache-Control'));
    }

    // The authorisation does not change with the query: a picture the pinned version does not hold is still not found.
    $unrelated = o15StoredImage($this->world);
    $this->get(p4Path($this->world, "/runs/{$this->run}/media/{$unrelated->id}?try=1"))->assertNotFound();
});

it('refuses a picture the pinned version does not hold, a scene picture of a withdrawn version included', function () {
    $unrelated = o15StoredImage($this->world);
    p4Media($this, $this->world, $this->run, $unrelated->id)->assertNotFound();

    // A newer version of the lesson with its own scene: its pictures are not this run's.
    $newer = contentVersionFor($this->world['content'], $this->world['curriculumVersion'], $this->world['author'], $this->world['outline']['topics'][0], ['status' => ContentVersionStatus::Draft]);
    $fresh = array_map(fn (): MediaAsset => o15StoredImage($this->world), range(1, 4));
    o15StoreScene([...$this->world, 'version' => $newer], sceneFixture(array_map(fn (MediaAsset $asset): string => $asset->id, $fresh)));

    foreach ($fresh as $asset) {
        p4Media($this, $this->world, $this->run, $asset->id)->assertNotFound();
    }

    p4Media($this, $this->world, $this->run, $this->ids[3])->assertOk();

    DB::table('content_versions')->where('id', $this->world['version']->id)->update([
        'status' => 'withdrawn', 'superseded_at' => null, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->world['reviewer']->id,
    ]);

    foreach ($this->ids as $id) {
        p4Media($this, $this->world, $this->run, $id)->assertNotFound();
    }
});

it('does not stream a scene picture whose file is not stored', function () {
    DB::table('media_assets')->where('id', $this->ids[2])->update(['status' => 'uploading']);

    p4Media($this, $this->world, $this->run, $this->ids[2])->assertNotFound();
    p4Media($this, $this->world, $this->run, $this->ids[1])->assertOk();
});

// ——— A scene is as long as the slides it plays: the minimum reading time of a question-less lesson ———

it('makes a question-less scene lesson wait three seconds a slide, at most a minute, like the same deck as pictures', function (int $slides, int $wait) {
    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    DB::table('content_block_translations')->whereIn('content_block_id', DB::table('content_blocks')->where('content_version_id', $second['version']->id)->pluck('id'))->delete();
    DB::table('content_blocks')->where('content_version_id', $second['version']->id)->delete();
    o15StoreScene($second, sceneOfSlides($this->ids[0], $slides), 'primary');

    $start = p4StartLesson($this, $second)->assertCreated()->assertJsonPath('data.has_questions', false)->assertJsonPath('data.read_wait_ms', $wait);
    $runId = $start->json('data.id');

    // A script that posts the completion a few seconds after the start gets nothing, however long the deck is.
    $this->travelTo(now()->addMilliseconds($wait - 1000));
    p4Check($this, $second, $runId, 1)->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step');
    expect(DB::table('learning_star_events')->count())->toBe(0);

    $this->travelTo(now()->addMilliseconds(1000));
    p4Check($this, $second, $runId, 1)->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.outcome', 'read');
})->with([
    'a scene of one slide' => [1, 3000],
    'a scene of two slides' => [2, 6000],
    'a scene of twelve slides' => [12, 36000],
    'a scene of forty slides, capped at a minute' => [40, 60000],
]);

// ——— The media of a published version is remembered; nothing that is decided per request is ———

it('remembers the media of a published version across requests, and loads no lesson for the next picture', function () {
    $version = ContentVersion::query()->findOrFail($this->world['version']->id);
    $key = ContentSnapshot::MEDIA_SET_KEY.$version->id.':'.$version->document_sha256;

    expect(Cache::has($key))->toBeFalse();

    p4Media($this, $this->world, $this->run, $this->ids[1])->assertOk();

    expect(Cache::has($key))->toBeTrue()
        ->and(array_keys((array) Cache::get($key)))->toEqualCanonicalizing($this->ids);

    // Warm: a deck asks for a picture after picture, and no slide, scene or block of the lesson is read again.
    DB::enableQueryLog();

    foreach ($this->ids as $id) {
        p4Media($this, $this->world, $this->run, $id)->assertOk();
    }

    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect(array_filter($queries, fn (string $query): bool => preg_match('/content_slide|content_block|content_check/', $query) === 1))->toBe([]);
});

it('never lets a withdrawn version, a foreign picture, a missing file or a foreign run through a remembered closure', function () {
    $version = ContentVersion::query()->findOrFail($this->world['version']->id);
    $key = ContentSnapshot::MEDIA_SET_KEY.$version->id.':'.$version->document_sha256;
    $unrelated = o15StoredImage($this->world);

    // Warm the closure first.
    p4Media($this, $this->world, $this->run, $this->ids[0])->assertOk();
    expect(Cache::has($key))->toBeTrue();

    // A picture of no scene of the version, a picture whose file is not stored.
    p4Media($this, $this->world, $this->run, $unrelated->id)->assertNotFound();
    DB::table('media_assets')->where('id', $this->ids[2])->update(['status' => 'uploading']);
    p4Media($this, $this->world, $this->run, $this->ids[2])->assertNotFound();
    p4Media($this, $this->world, $this->run, $this->ids[1])->assertOk();

    // The run of another student.
    $other = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4StartLesson($this, $other)->assertCreated();
    p4Media($this, $other, $this->run, $this->ids[1])->assertNotFound();

    // The version withdrawn: the closure is still remembered, and still of no use to anyone.
    DB::table('content_versions')->where('id', $version->id)->update([
        'status' => 'withdrawn', 'superseded_at' => null, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->world['reviewer']->id,
    ]);

    expect(Cache::has($key))->toBeTrue();

    foreach ([$this->ids[0], $this->ids[1], $this->ids[3]] as $id) {
        p4Media($this, $this->world, $this->run, $id)->assertNotFound();
    }
});

it('remembers only the closure of a final version with a hash, and by that hash', function () {
    $topic = $this->world['outline']['topics'][0];
    $draft = contentVersionFor($this->world['content'], $this->world['curriculumVersion'], $this->world['author'], $topic, ['status' => ContentVersionStatus::Draft]);
    $other = contentFor($this->world['curriculum'], $this->world['author']);
    $published = contentVersionFor($other, $this->world['curriculumVersion'], $this->world['author'], $topic, ['status' => ContentVersionStatus::Published], $this->world['reviewer']);
    $fresh = array_map(fn (): MediaAsset => o15StoredImage($this->world), range(1, 4));
    $freshIds = array_map(fn (MediaAsset $asset): string => $asset->id, $fresh);

    foreach ([$draft, $published] as $version) {
        o15StoreScene([...$this->world, 'version' => $version], sceneFixture($freshIds));
    }

    // A draft is read every time: an edit shows at once, and nothing is remembered.
    $edited = sceneFixture([$freshIds[0], $freshIds[1], $freshIds[2], $this->ids[3]]);
    $slideOf = fn (ContentVersion $version): string => (string) DB::table('content_slides')->where('content_version_id', $version->id)->value('id');

    expect(array_keys(ContentSnapshot::mediaIdSet($draft)))->toEqualCanonicalizing($freshIds);

    DB::table('content_slide_translations')->where('content_slide_id', $slideOf($draft))->update(['scene' => json_encode($edited, JSON_UNESCAPED_UNICODE)]);

    expect(array_keys(ContentSnapshot::mediaIdSet($draft->refresh())))->toEqualCanonicalizing([$freshIds[0], $freshIds[1], $freshIds[2], $this->ids[3]])
        ->and(Cache::has(ContentSnapshot::MEDIA_SET_KEY.$draft->id.':'))->toBeFalse();

    // A published version with its hash is remembered under that hash: the lesson of a final version never changes.
    $key = fn (string $hash): string => ContentSnapshot::MEDIA_SET_KEY.$published->id.':'.$hash;
    $hash = (string) $published->document_sha256;

    expect(array_keys(ContentSnapshot::mediaIdSet($published)))->toEqualCanonicalizing($freshIds)
        ->and(Cache::has($key($hash)))->toBeTrue();

    DB::table('content_slide_translations')->where('content_slide_id', $slideOf($published))->update(['scene' => json_encode($edited, JSON_UNESCAPED_UNICODE)]);

    expect(array_keys(ContentSnapshot::mediaIdSet($published->refresh())))->toEqualCanonicalizing($freshIds);

    // Another hash is another document: it is read again, and remembered in its turn.
    DB::table('content_versions')->where('id', $published->id)->update(['document_sha256' => str_repeat('b', 64)]);

    expect(array_keys(ContentSnapshot::mediaIdSet($published->refresh())))->toEqualCanonicalizing([$freshIds[0], $freshIds[1], $freshIds[2], $this->ids[3]])
        ->and(Cache::has($key(str_repeat('b', 64))))->toBeTrue();
});

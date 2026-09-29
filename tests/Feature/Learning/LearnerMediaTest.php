<?php

/*
| Learner media (Phase 4, spec §8.1, §8.2 L10): a run streams only the
| stored media of its pinned content version (block pictures and audio,
| slide pictures, Lottie data as application/json, slide narration), with
| the Phase 3 stream headers, while that version is not withdrawn and the
| run is the student's own in the current class. Anything else is 404
| before any stream; the delivered lesson points at these URLs.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * A stored medium with its file on the fake content-media disk.
 *
 * @param  array<string, mixed>  $state
 */
function p4StoredMedia(array $world, MediaKind $kind, array $state = []): MediaAsset
{
    $asset = $kind === MediaKind::Lottie ? lottieMediaFor($world['author'], $state) : mediaAssetFor($world['author'], $kind, $state);
    Storage::disk('content_media')->put($asset->storage_path, match ($kind) {
        MediaKind::Lottie => lottieBytes(lottieDocument()),
        MediaKind::Image => 'webp-bytes',
        default => 'mp3-bytes',
    });

    return $asset;
}

beforeEach(function () {
    Storage::fake('content_media');
    $this->world = p4World();
    $version = $this->world['version'];

    $this->media = [
        'block_image' => p4StoredMedia($this->world, MediaKind::Image),
        'block_audio' => p4StoredMedia($this->world, MediaKind::Audio),
        'slide_picture' => p4StoredMedia($this->world, MediaKind::Image),
        'narration' => p4StoredMedia($this->world, MediaKind::Audio),
        'lottie' => p4StoredMedia($this->world, MediaKind::Lottie),
    ];

    $picture = blockFor($version, BlockType::Image, Variant::Primary, 2, ['decorative' => false], ['image_media_id' => $this->media['block_image']->id, 'image_media_kind' => 'image']);
    blockTranslationFor($picture, 'bn', ['alt' => 'তিন সারি আম']);
    $audio = blockFor($version, BlockType::Audio, Variant::Primary, 3);
    blockTranslationFor($audio, 'bn', ['transcript' => 'শোনার লেখা'], $this->media['block_audio']);
    slideFor($version, $this->media['slide_picture'], 'real_life', 1, [], ['audio_media_id' => $this->media['narration']->id, 'audio_media_kind' => 'audio', 'transcript' => 'বর্ণনা']);
    slideFor($version, $this->media['lottie'], 'real_life', 2);

    $this->run = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
});

it('streams every medium of the pinned version with the stream headers, a Lottie as JSON', function () {
    foreach ($this->media as $name => $asset) {
        $response = p4Media($this, $this->world, $this->run, $asset->id)->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith($asset->mime_type)
            ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-cache')
            ->and($response->headers->get('ETag'))->toBe('"'.$asset->sha256.'"')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    }

    expect(p4Media($this, $this->world, $this->run, $this->media['lottie']->id)->headers->get('Content-Type'))->toStartWith('application/json');
    p4Media($this, $this->world, $this->run, strtoupper($this->media['block_image']->id))->assertOk();
});

it('points the delivered lesson at the run\'s media route', function () {
    $lesson = p4ShowRun($this, $this->world, $this->run)->assertOk()->json('data.lesson');
    $base = '/api/v1/institutes/'.$this->world['institute']->id.'/learning/runs/'.$this->run.'/media/';

    expect($lesson['document_sha256'])->toBeNull()
        ->and($lesson['variants'][0]['blocks'][1]['media']['url'])->toBe($base.$this->media['block_image']->id)
        ->and($lesson['variants'][0]['blocks'][2]['media']['url'])->toBe($base.$this->media['block_audio']->id);

    $slides = p4Confuse($this, $this->world, $this->run, 'primary')->assertOk()->json('data.variant.deck.slides');
    expect($slides[0]['visual']['url'])->toBe($base.$this->media['slide_picture']->id)
        ->and($slides[0]['narration']['url'])->toBe($base.$this->media['narration']->id)
        ->and($slides[1]['visual']['url'])->toBe($base.$this->media['lottie']->id)
        ->and($slides[1]['visual']['mime_type'])->toBe('application/json');

    $this->get($slides[1]['visual']['url'])->assertOk();
});

it('answers 404 for media outside the pinned version, not stored, or of a withdrawn version', function () {
    $unrelated = p4StoredMedia($this->world, MediaKind::Image);
    $uploading = p4StoredMedia($this->world, MediaKind::Image, ['status' => MediaStatus::Uploading]);
    p4Media($this, $this->world, $this->run, $unrelated->id)->assertNotFound();
    p4Media($this, $this->world, $this->run, $uploading->id)->assertNotFound();
    p4Media($this, $this->world, $this->run, newUlid())->assertNotFound();
    p4Media($this, $this->world, $this->run, 'not-a-ulid')->assertNotFound();
    p4Media($this, $this->world, newUlid(), $this->media['block_image']->id)->assertNotFound();

    // A newer version of the same content: its own media are not the run's.
    $this->world['version']->forceFill(['status' => ContentVersionStatus::Superseded, 'superseded_at' => now()])->save();
    $newer = contentVersionFor($this->world['content'], $this->world['curriculumVersion'], $this->world['author'], $this->world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $this->world['reviewer']);
    contentConceptFor($newer, $this->world['outline']['concepts']['first']);
    $fresh = p4StoredMedia($this->world, MediaKind::Image);
    slideFor($newer, $fresh, 'primary', 1);
    p4Media($this, $this->world, $this->run, $fresh->id)->assertNotFound();
    p4Media($this, $this->world, $this->run, $this->media['block_image']->id)->assertOk();

    // The pinned version withdrawn: nothing streams any more.
    DB::table('content_versions')->where('id', $this->world['version']->id)->update([
        'status' => 'withdrawn', 'superseded_at' => null, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->world['reviewer']->id,
    ]);

    foreach ($this->media as $asset) {
        p4Media($this, $this->world, $this->run, $asset->id)->assertNotFound();
    }
});

it('streams nothing of another student\'s run, nor to a guardian or an instructor', function () {
    $classmate = studentMemberOf($this->world['institute'], 'sp4classmate');
    enrollmentFor($this->world['section'], membershipOf($classmate, $this->world['institute']), $this->world['admin'], ['status' => EnrollmentStatus::Active]);
    p4Media($this, [...$this->world, 'student' => $classmate], $this->run, $this->media['block_image']->id)->assertNotFound();

    [$teacher] = instructorMember($this->world['institute']);
    actAs($this, $teacher);
    $this->get(p4Path($this->world, "/runs/{$this->run}/media/{$this->media['block_image']->id}"))->assertForbidden();

    actAs($this, guardianUser());
    $this->get(p4Path($this->world, "/runs/{$this->run}/media/{$this->media['block_image']->id}"))->assertNotFound();
});

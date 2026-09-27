<?php

/*
| Shared helpers for database-backed content tests (Phase 3): fixture
| builders written directly (not through the Actions), and byte generators
| for synthetic media. The JPEG generator can carry an APP1 and a COM
| segment with the marker VTH-GPS-FIXTURE; the MP3 generator can carry an
| ID3v2 and an ID3v1 tag with the marker VTH-ID3-FIXTURE. Every generated MP3
| has at least 10 frames.
*/

require_once __DIR__.'/Curriculum.php';

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentBlock;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;

const GPS_FIXTURE_MARKER = 'VTH-GPS-FIXTURE';
const ID3_FIXTURE_MARKER = 'VTH-ID3-FIXTURE';

if (! function_exists('contentFor')) {
    function contentFor(Curriculum $curriculum, User $by, ContentAnchor $anchor = ContentAnchor::Topic, ContentKind $kind = ContentKind::Lesson): Content
    {
        $content = new Content;
        $content->forceFill([
            'curriculum_id' => $curriculum->id,
            'kind' => $kind,
            'anchor' => $anchor,
            'created_by_user_id' => $by->id,
        ])->save();

        return $content->refresh();
    }

    /**
     * A content version pinned to a curriculum version, with a Bangla title.
     * Status timestamps follow the status; a published, superseded or
     * withdrawn version needs a reviewer other than the author.
     *
     * @param  array<string, mixed>  $state
     */
    function contentVersionFor(Content $content, CurriculumVersion $pin, User $author, ?CurriculumTopic $topic = null, array $state = [], ?User $reviewer = null, ?CurriculumExercise $exercise = null): ContentVersion
    {
        $status = $state['status'] ?? ContentVersionStatus::Draft;
        $status = $status instanceof ContentVersionStatus ? $status : ContentVersionStatus::from($status);
        $reviewed = in_array($status, [ContentVersionStatus::InReview, ContentVersionStatus::Published, ContentVersionStatus::Superseded, ContentVersionStatus::Withdrawn], true);
        $published = in_array($status, [ContentVersionStatus::Published, ContentVersionStatus::Superseded, ContentVersionStatus::Withdrawn], true);

        $version = new ContentVersion;
        $version->forceFill([
            'content_id' => $content->id,
            'curriculum_id' => $content->curriculum_id,
            'anchor' => $content->anchor,
            'curriculum_version_id' => $pin->id,
            'curriculum_topic_id' => $topic?->id,
            'curriculum_exercise_id' => $exercise?->id,
            'version_number' => ((int) ContentVersion::query()->where('content_id', $content->id)->max('version_number')) + 1,
            'status' => $status,
            'author_user_id' => $author->id,
            'submitted_at' => $reviewed ? now() : null,
            'document_sha256' => $reviewed ? str_repeat('c', 64) : null,
            'published_at' => $published ? now() : null,
            'published_by_user_id' => $published ? ($reviewer ?? throw new InvalidArgumentException('A published version needs a reviewer.'))->id : null,
            'superseded_at' => $status === ContentVersionStatus::Superseded ? now() : null,
            'withdrawn_at' => $status === ContentVersionStatus::Withdrawn ? now() : null,
            'withdrawn_by_user_id' => $status === ContentVersionStatus::Withdrawn ? $reviewer?->id : null,
            'discarded_at' => $status === ContentVersionStatus::Discarded ? now() : null,
            'discarded_by_user_id' => $status === ContentVersionStatus::Discarded ? $author->id : null,
            ...array_diff_key($state, ['status' => true]),
        ])->save();

        DB::table('content_version_translations')->insert([
            'content_version_id' => $version->id, 'locale' => 'bn', 'title' => 'পরীক্ষামূলক পাঠ', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $version->refresh();
    }

    function contentConceptFor(ContentVersion $version, LearningConcept $concept): void
    {
        DB::table('content_version_concepts')->insert([
            'content_version_id' => $version->id,
            'curriculum_version_id' => $version->curriculum_version_id,
            'learning_concept_id' => $concept->id,
        ]);
    }

    /**
     * A stored media row (no file is written).
     *
     * @param  array<string, mixed>  $state
     */
    function mediaAssetFor(User $by, MediaKind $kind = MediaKind::Image, array $state = []): MediaAsset
    {
        $id = newUlid();
        $asset = new MediaAsset;
        $asset->forceFill([
            'id' => $id,
            'kind' => $kind,
            'status' => MediaStatus::Stored,
            'disk' => 'content_media',
            'storage_path' => $kind->value.'/'.$id,
            'mime_type' => $kind === MediaKind::Image ? 'image/webp' : 'audio/mpeg',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', $id),
            'source_sha256' => hash('sha256', 'source'.$id),
            'width' => $kind === MediaKind::Image ? 64 : null,
            'height' => $kind === MediaKind::Image ? 48 : null,
            'label' => 'পরীক্ষার মিডিয়া',
            'uploaded_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $asset->refresh();
    }

    /**
     * A block of a content version. Settings are stored as a JSON object.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $state
     */
    function blockFor(ContentVersion $version, BlockType $type, Variant $variant = Variant::Primary, int $position = 1, array $settings = [], array $state = []): ContentBlock
    {
        $block = new ContentBlock;
        $block->forceFill([
            'content_version_id' => $version->id,
            'lineage_id' => newUlid(),
            'variant' => $variant,
            'position' => $position,
            'type' => $type,
            'settings' => json_encode((object) $settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ...$state,
        ])->save();

        return $block;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    function blockTranslationFor(ContentBlock $block, string $locale, array $body, ?MediaAsset $audio = null): void
    {
        DB::table('content_block_translations')->insert([
            'content_block_id' => $block->id,
            'block_type' => $block->type->value,
            'locale' => $locale,
            'body' => json_encode((object) $body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'audio_media_id' => $audio?->id,
            'audio_media_kind' => $audio !== null ? 'audio' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A truecolour PNG (RGBA, colour type 6) with a transparent top-left
     * pixel, encoded by GD.
     */
    function pngBytes(int $width = 64, int $height = 48): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocatealpha($image, 30, 120, 200, 0));
        imagesetpixel($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * A baseline JPEG encoded by GD. With $markers, an APP1 (Exif) segment
     * and a COM segment carrying VTH-GPS-FIXTURE are inserted after SOI;
     * $orientation adds a minimal EXIF IFD0 with that orientation tag.
     */
    function jpegBytes(int $width = 64, int $height = 48, bool $markers = false, ?int $orientation = null): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 200, 90, 40));

        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();

        $segments = '';

        if ($orientation !== null || $markers) {
            // Little-endian TIFF header with one IFD0 entry (Orientation, SHORT).
            $tiff = 'II'.pack('v', 42).pack('V', 8).pack('v', 1)
                .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientation ?? 1).pack('v', 0)
                .pack('V', 0);
            $payload = "Exif\0\0".$tiff.($markers ? GPS_FIXTURE_MARKER : '');
            $segments .= "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
        }

        if ($markers) {
            $comment = GPS_FIXTURE_MARKER.' comment';
            $segments .= "\xFF\xFE".pack('n', strlen($comment) + 2).$comment;
        }

        return substr($jpeg, 0, 2).$segments.substr($jpeg, 2);
    }

    /**
     * Silent MPEG-1 Layer III frames (128 kbit/s, 44.1 kHz, no padding):
     * each is FF FB 90 64 followed by 413 zero bytes (417 bytes). With $id3,
     * an ID3v2.3 tag is prepended and an ID3v1 tag appended, both carrying
     * VTH-ID3-FIXTURE. $trailing bytes are appended after everything. At least
     * 10 frames are always generated.
     */
    function mp3Bytes(int $frames = 20, bool $id3 = false, string $trailing = ''): string
    {
        // Never fewer than 10 frames: a too-short file is built by the test itself.
        $audio = str_repeat("\xFF\xFB\x90\x64".str_repeat("\0", 413), max(10, $frames));

        if (! $id3) {
            return $audio.$trailing;
        }

        $text = "\x00".ID3_FIXTURE_MARKER;
        $frame = 'TIT2'.pack('N', strlen($text))."\x00\x00".$text;
        $size = strlen($frame);
        $syncsafe = chr(($size >> 21) & 0x7F).chr(($size >> 14) & 0x7F).chr(($size >> 7) & 0x7F).chr($size & 0x7F);
        $id3v2 = 'ID3'."\x03\x00\x00".$syncsafe.$frame;
        $id3v1 = 'TAG'.str_pad(ID3_FIXTURE_MARKER, 30, "\0").str_repeat("\0", 30 + 30 + 4 + 30)."\xFF";

        return $id3v2.$audio.$id3v1.$trailing;
    }
}

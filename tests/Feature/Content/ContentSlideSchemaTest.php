<?php

/*
| Phase 4 slide tables T8, T9 and the Lottie media widening M21 (spec
| §3.2, §3.3): columns, named foreign keys, uniques and CHECKs; media_assets
| gains duration_ms and exactly the v2 CHECKs; existing image and audio
| rows stay valid; and the raw rows the database refuses.
*/

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Content\Enums\MediaKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = publishedOutline(curriculumFor($this->author), $this->author, $this->reviewer);
    $pin = $this->outline['version'];
    $this->version = contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0]);
    $this->image = mediaAssetFor($this->author, MediaKind::Image);
    $this->audio = mediaAssetFor($this->author, MediaKind::Audio);
    $this->lottie = lottieMediaFor($this->author);
});

it('declares the slide tables exactly', function (string $table, array $columns, array $foreignKeys, array $uniques, array $indexes, array $checks) {
    expect(p4Columns($table))->toBe($columns)
        ->and(p4ForeignKeys($table))->toBe($foreignKeys)
        ->and(p4Indexes($table, true))->toBe($uniques)
        ->and(p4Indexes($table, false))->toBe($indexes)
        ->and(p4ConstraintNames($table, 'CHECK'))->toBe(collect($checks)->map(fn (string $name): string => "{$table}_{$name}_check")->sort()->values()->all());
})->with([
    'T8' => ['content_slides',
        ['id' => 'char(26)', 'content_version_id' => 'char(26)', 'lineage_id' => 'char(26)', 'variant' => 'varchar(16)', 'position' => 'smallint unsigned', 'type' => 'varchar(8)',
            'hold_seconds' => 'tinyint unsigned null', 'loop_animation' => 'tinyint(1)', 'still_frame' => 'varchar(8) null', 'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        ['content_slides_version_fk' => ['content_versions', ['content_version_id'], ['id']]],
        ['content_slides_lineage_unique' => ['content_version_id', 'lineage_id'], 'content_slides_type_scope_unique' => ['id', 'type']],
        ['content_slides_order_index' => ['content_version_id', 'variant', 'position']],
        ['hold', 'loop', 'position', 'still', 'type', 'variant'],
    ],
    'T9' => ['content_slide_translations',
        ['content_slide_id' => 'char(26)', 'slide_type' => 'varchar(8)', 'locale' => 'varchar(8)', 'visual_media_id' => 'char(26)', 'visual_media_kind' => 'varchar(8)',
            'alt' => 'varchar(600) null', 'caption' => 'varchar(250) null', 'transcript' => 'varchar(3000) null', 'audio_media_id' => 'char(26) null', 'audio_media_kind' => 'varchar(8) null',
            'created_at' => 'timestamp null', 'updated_at' => 'timestamp null'],
        [
            'content_slide_translations_audio_fk' => ['media_assets', ['audio_media_id', 'audio_media_kind'], ['id', 'kind']],
            'content_slide_translations_slide_fk' => ['content_slides', ['content_slide_id', 'slide_type'], ['id', 'type']],
            'content_slide_translations_visual_fk' => ['media_assets', ['visual_media_id', 'visual_media_kind'], ['id', 'kind']],
        ],
        [],
        [
            'content_slide_translations_audio_fk_index' => ['audio_media_id', 'audio_media_kind'],
            'content_slide_translations_slide_fk_index' => ['content_slide_id', 'slide_type'],
            'content_slide_translations_visual_fk_index' => ['visual_media_id', 'visual_media_kind'],
        ],
        ['alt', 'audio', 'caption', 'locale', 'transcript', 'transcript_audio', 'visual'],
    ],
]);

it('widens media_assets with duration_ms and exactly the v2 CHECKs', function () {
    $columns = p4Columns('media_assets');

    expect($columns['duration_ms'])->toBe('int unsigned null')
        ->and(array_keys($columns))->toBe([
            'id', 'kind', 'status', 'disk', 'storage_path', 'mime_type', 'size_bytes', 'sha256', 'source_sha256', 'width', 'height', 'duration_ms',
            'label', 'scan_status', 'uploaded_by_user_id', 'created_at', 'updated_at',
        ])
        ->and(p4ConstraintNames('media_assets', 'CHECK'))->toBe([
            'media_assets_dimensions_v2_check', 'media_assets_duration_check', 'media_assets_kind_v2_check', 'media_assets_label_check',
            'media_assets_scan_check', 'media_assets_size_check', 'media_assets_status_check', 'media_assets_type_v2_check',
        ]);
});

it('keeps existing image and audio rows valid and accepts a Lottie row with its duration', function () {
    expect(DB::table('media_assets')->whereIn('kind', ['image', 'audio'])->whereNull('duration_ms')->count())->toBe(2)
        ->and($this->lottie->kind)->toBe(MediaKind::Lottie)
        ->and($this->lottie->duration_ms)->toBe(2000)
        ->and($this->lottie->storage_path)->toBe('lottie/'.$this->lottie->id);

    lottieMediaFor($this->author, ['duration_ms' => 1]);
    lottieMediaFor($this->author, ['duration_ms' => 600000, 'width' => 2048, 'height' => 16]);
    DB::table('media_assets')->where('id', $this->image->id)->update(['label' => 'নতুন নাম']);

    expect(DB::table('media_assets')->where('kind', 'lottie')->count())->toBe(3);
});

it('refuses media rows that break the Lottie rules', function (MediaKind $kind, array $state) {
    learningRefused(fn () => mediaAssetFor($this->author, $kind, $state));
})->with([
    'a Lottie without duration' => [MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => 200, 'height' => 200]],
    'a Lottie stored as WebP' => [MediaKind::Lottie, ['mime_type' => 'image/webp', 'width' => 200, 'height' => 200, 'duration_ms' => 2000]],
    'a Lottie without dimensions' => [MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => null, 'height' => null, 'duration_ms' => 2000]],
    'a Lottie of zero milliseconds' => [MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => 200, 'height' => 200, 'duration_ms' => 0]],
    'a Lottie over ten minutes' => [MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => 200, 'height' => 200, 'duration_ms' => 600001]],
    'an image with a duration' => [MediaKind::Image, ['duration_ms' => 2000]],
    'audio with a duration' => [MediaKind::Audio, ['duration_ms' => 2000]],
    'an image stored as JSON' => [MediaKind::Image, ['mime_type' => 'application/json']],
    'audio with dimensions' => [MediaKind::Audio, ['width' => 10, 'height' => 10]],
]);

it('refuses an unknown media kind', function () {
    $id = newUlid();

    learningRefused(fn () => DB::table('media_assets')->insert([
        'id' => $id, 'kind' => 'video', 'status' => 'stored', 'disk' => 'content_media', 'storage_path' => 'video/'.$id, 'mime_type' => 'video/mp4',
        'size_bytes' => 10, 'sha256' => str_repeat('d', 64), 'source_sha256' => str_repeat('e', 64), 'label' => 'ভিডিও', 'uploaded_by_user_id' => $this->author->id,
    ]));
});

it('keeps each slide\'s visual of its own type and its narration audio', function () {
    $picture = slideFor($this->version, $this->image);
    $animation = slideFor($this->version, $this->lottie, 'primary', 2);
    $row = fn (string $slideId, string $type, array $overrides = []) => DB::table('content_slide_translations')->insert([
        'content_slide_id' => $slideId, 'slide_type' => $type, 'locale' => 'en', 'visual_media_id' => $this->image->id, 'visual_media_kind' => 'image', 'alt' => 'A picture', ...$overrides,
    ]);

    learningRefused(fn () => $row($picture->id, 'image', ['visual_media_id' => $this->audio->id, 'visual_media_kind' => 'audio']));
    learningRefused(fn () => $row($picture->id, 'image', ['visual_media_id' => $this->audio->id]));
    learningRefused(fn () => $row($animation->id, 'lottie'));
    learningRefused(fn () => $row($animation->id, 'image'));
    learningRefused(fn () => $row($picture->id, 'image', ['audio_media_id' => $this->image->id, 'audio_media_kind' => 'image']));
    learningRefused(fn () => $row($picture->id, 'image', ['audio_media_id' => $this->image->id, 'audio_media_kind' => 'audio']));
    learningRefused(fn () => $row($picture->id, 'image', ['audio_media_id' => $this->audio->id]));
    learningRefused(fn () => $row($picture->id, 'image', ['transcript' => 'শুধু লেখা, কোনো শব্দ নেই']));
    learningRefused(fn () => $row($picture->id, 'image', ['alt' => '']));
    learningRefused(fn () => $row($picture->id, 'image', ['caption' => '']));
    learningRefused(fn () => $row($picture->id, 'image', ['alt' => str_repeat('a', 601)]));
    learningRefused(fn () => $row($picture->id, 'image', ['locale' => 'fr']));

    $row($picture->id, 'image', ['audio_media_id' => $this->audio->id, 'audio_media_kind' => 'audio', 'transcript' => str_repeat('ক', 3000), 'caption' => str_repeat('গ', 250), 'alt' => str_repeat('খ', 600)]);
    $row($animation->id, 'lottie', ['visual_media_id' => $this->lottie->id, 'visual_media_kind' => 'lottie']);
    learningRefused(fn () => $row($picture->id, 'image'));

    expect(DB::table('content_slide_translations')->count())->toBe(4);
});

it('refuses slides that break the variant, position, hold, loop or still-frame rules', function (array $state) {
    learningRefused(fn () => DB::table('content_slides')->insert([
        'id' => newUlid(), 'content_version_id' => $this->version->id, 'lineage_id' => newUlid(), 'variant' => 'primary', 'position' => 1, 'type' => 'image', ...$state,
    ]));
})->with([
    'an unknown variant' => [['variant' => 'funny']],
    'an unknown type' => [['type' => 'video']],
    'position 0' => [['position' => 0]],
    'position 41' => [['position' => 41]],
    'a hold of 2 s' => [['hold_seconds' => 2]],
    'a hold of 121 s' => [['hold_seconds' => 121]],
    'a loop on an image slide' => [['loop_animation' => true]],
    'a still frame on an image slide' => [['still_frame' => 'first']],
    'a Lottie slide without a still frame' => [['type' => 'lottie']],
    'an unknown still frame' => [['type' => 'lottie', 'still_frame' => 'middle']],
    'another version' => [['content_version_id' => newUlid()]],
]);

it('accepts slides at their bounds and one lineage per version', function () {
    $insert = fn (array $state) => DB::table('content_slides')->insert([
        'id' => newUlid(), 'content_version_id' => $this->version->id, 'lineage_id' => newUlid(), 'variant' => 'primary', 'position' => 1, 'type' => 'image', ...$state,
    ]);

    $insert(['position' => 40, 'hold_seconds' => 120]);
    $insert(['hold_seconds' => 3, 'variant' => 'small_steps']);
    $insert(['type' => 'lottie', 'still_frame' => 'first', 'loop_animation' => true]);
    $insert(['type' => 'lottie', 'still_frame' => 'last', 'hold_seconds' => null]);

    $lineage = (string) DB::table('content_slides')->value('lineage_id');
    learningRefused(fn () => $insert(['lineage_id' => $lineage]));

    expect(DB::table('content_slides')->count())->toBe(4);
});

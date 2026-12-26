<?php

/*
| Interactive scene slides in the whole-document save, submit, review and
| copy (owner decision O-16, docs/interactive-slides.md): a slide of type
| `scene` carries a PowerPoint deck turned into an inert scene. Round trip
| and lineage, the rules of the scene row (poster picture, alt text, no
| timing, no narration, alone in its variant), every refusal at its path with
| its `content.validation.scene_*` message, media of the right kind, English
| all-or-nothing with its own pictures, the 30/60 slide limits, the content
| hash (frozen at submit, the pictures' bytes part of it), the media closure
| of the version, the submit problems and the copy into a new version, and
| the delivery of a scene (Studio preview and both library lessons, D-198)
| with its pictures streamed only when they belong to the version.
*/

require_once __DIR__.'/../../Helpers/Scene.php';
require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Slides\SceneValidator;
use App\Modules\Content\Support\ContentDocumentHash;
use App\Modules\Content\Support\ContentSnapshot;
use App\Support\Audit\AuditLog;
use App\Support\Hashing\CanonicalJson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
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
    $this->detail = ['version' => 1, 'topic' => ['id' => $this->outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $this->outline['concepts']['first']->id]]];
    $this->bn = array_map(fn (): MediaAsset => mediaAssetFor($this->author, MediaKind::Image), range(1, 4));
    $this->en = array_map(fn (): MediaAsset => mediaAssetFor($this->author, MediaKind::Image), range(1, 4));
    $this->audio = mediaAssetFor($this->author, MediaKind::Audio);
    $this->scene = sceneFixture(o15Ids($this->bn));
    $this->sceneEn = o15English($this->scene, o15Ids($this->en));
});

/**
 * @param  list<MediaAsset>  $assets
 * @return list<string>
 */
function o15Ids(array $assets): array
{
    return array_values(array_map(fn (MediaAsset $asset): string => $asset->id, $assets));
}

/**
 * The Bangla scene's English twin: the same structure with English texts and its own pictures.
 *
 * @param  array<string, mixed>  $scene
 * @param  list<string>  $pictures
 * @return array<string, mixed>
 */
function o15English(array $scene, array $pictures): array
{
    $english = sceneFixture($pictures);
    $english['slides'][0]['alt'] = 'First slide: which number is right?';
    $english['slides'][1]['alt'] = 'Second slide';
    $english['slides'][0]['layers'][0]['label'] = 'Try again';
    $english['slides'][0]['hotspots'][0]['label'] = '778';
    $english['slides'][0]['hotspots'][1]['label'] = '768';
    $english['slides'][1]['hotspots'][0]['label'] = 'Again';
    $english['slides'][1]['hotspots'][1]['label'] = 'Finish';

    return $english;
}

/**
 * A document of the draft whose primary variant is a slide deck.
 *
 * @param  array<string, list<array<string, mixed>>>  $slides
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function o15Document(array $detail, array $slides, array $overrides = []): array
{
    $document = lessonDocument($detail, $overrides);
    $document['variants']['primary'] = $overrides['variants']['primary'] ?? [];
    $document['slides'] = slidesInput($slides);

    return $document;
}

/**
 * A scene (or any array) as canonical JSON, so that key order and storage never matter but types do.
 */
function o15Canon(mixed $value): string
{
    return CanonicalJson::encode((array) $value);
}

it('saves a scene slide and answers it with the scene, the poster picture and every picture as media', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $slide = $saved['slides']['primary'][0];

    expect(array_keys($slide))->toBe(['id', 'lineage_id', 'position', 'type', 'hold_seconds', 'loop', 'still_frame', 'translations'])
        ->and($slide)->toMatchArray(['position' => 1, 'type' => 'scene', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null])
        ->and(array_keys($slide['translations']['bn']))->toBe(['visual_media_id', 'alt', 'caption', 'transcript', 'audio_media_id', 'scene'])
        ->and($slide['translations']['bn'])->toMatchArray([
            'visual_media_id' => $this->bn[0]->id, 'alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?', 'caption' => null, 'transcript' => null, 'audio_media_id' => null,
        ])
        ->and(o15Canon($slide['translations']['bn']['scene']))->toBe(o15Canon($this->scene))
        ->and($slide['translations']['en'])->toBeNull()
        ->and(array_column($saved['media'], 'id'))->toEqualCanonicalizing(o15Ids($this->bn))
        ->and($saved['variants']['primary'])->toBe([])
        ->and($saved['problems'])->toBe([])
        ->and(DB::table('content_slides')->where('id', $slide['id'])->first(['type', 'hold_seconds', 'loop_animation', 'still_frame']))
        ->toEqual((object) ['type' => 'scene', 'hold_seconds' => null, 'loop_animation' => 0, 'still_frame' => null])
        ->and(DB::table('content_slide_translations')->where('content_slide_id', $slide['id'])->first(['slide_type', 'visual_media_id', 'visual_media_kind', 'alt', 'audio_media_id']))
        ->toEqual((object) ['slide_type' => 'scene', 'visual_media_id' => $this->bn[0]->id, 'visual_media_kind' => 'image', 'alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?', 'audio_media_id' => null]);

    $stored = json_decode((string) DB::table('content_slide_translations')->where('content_slide_id', $slide['id'])->value('scene'), true);

    expect(o15Canon($stored))->toBe(o15Canon($this->scene));

    $reloaded = $this->getJson(lessonPath($this->draft['id']))->assertOk()->json('data');

    expect(o15Canon($reloaded['slides']))->toBe(o15Canon($saved['slides']));
});

it('re-saves a scene unchanged, keeps its lineage and replaces the scene when it changes', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $slide = $saved['slides']['primary'][0];

    $again = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'slides' => slidesFrom($saved)])->assertOk()->json('data');

    expect(o15Canon($again['slides']))->toBe(o15Canon($saved['slides']));

    // A new scene in the same slide: another second-slide text and an extra hotspot, the same poster.
    $changed = $this->scene;
    $changed['slides'][1]['alt'] = 'নতুন দ্বিতীয় স্লাইড';
    $changed['slides'][1]['hotspots'][] = ['key' => 'h3', 'x' => 700, 'y' => 100, 'w' => 200, 'h' => 80, 'label' => 'প্রথমে', 'jump' => ['rel' => 'first'], 'steps' => [], 'layer' => null];
    $input = slidesFrom($again);
    $input['primary'][0]['translations']['bn'] = sceneRowInput($changed);

    $edited = saveLessonVia($this, $again['id'], [...lessonDocumentFrom($again), 'slides' => $input])->assertOk()->json('data');

    expect($edited['slides']['primary'][0]['id'])->toBe($slide['id'])
        ->and($edited['slides']['primary'][0]['lineage_id'])->toBe($slide['lineage_id'])
        ->and(o15Canon($edited['slides']['primary'][0]['translations']['bn']['scene']))->toBe(o15Canon($changed))
        ->and(DB::table('content_slides')->count())->toBe(1)
        ->and(DB::table('content_slide_translations')->count())->toBe(1);

    // Replacing the scene slide by an empty variant removes it with its row.
    $removed = saveLessonVia($this, $edited['id'], [...lessonDocumentFrom($edited), 'slides' => slidesInput()])->assertOk()->json('data');

    expect($removed['slides']['primary'])->toBe([])
        ->and(DB::table('content_slide_translations')->count())->toBe(0);
});

it('stores numbers the way it returns them: whole numbers as integers, fractions unchanged', function () {
    $scene = $this->scene;
    $scene['slides'][0]['hotspots'][0]['x'] = 220.0;
    $scene['slides'][0]['animations'][0]['effect']['by'] = [1.05, 1.5];
    $scene['slides'][0]['layers'][0]['x'] = 4.25;

    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($scene)]]))->assertOk()->json('data');
    $stored = $saved['slides']['primary'][0]['translations']['bn']['scene'];

    expect($stored['slides'][0]['hotspots'][0]['x'])->toBe(220)
        ->and($stored['slides'][0]['animations'][0]['effect']['by'])->toBe([1.05, 1.5])
        ->and($stored['slides'][0]['layers'][0]['x'])->toBe(4.25);
});

it('keeps a scene slide and an English twin with their own pictures, all-or-nothing', function () {
    $document = o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene, $this->sceneEn)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $saved = saveLessonVia($this, $this->draft['id'], $document)->assertOk()->json('data');
    $translations = $saved['slides']['primary'][0]['translations'];

    expect($saved['problems'])->toBe([])
        ->and($translations['en'])->toMatchArray(['visual_media_id' => $this->en[0]->id, 'alt' => 'First slide: which number is right?'])
        ->and(o15Canon($translations['en']['scene']))->toBe(o15Canon($this->sceneEn))
        ->and(array_column($saved['media'], 'id'))->toEqualCanonicalizing([...o15Ids($this->bn), ...o15Ids($this->en)]);

    // English is complete: the preview serves it.
    $this->getJson(lessonPath($saved['id'], 'preview').'?locale=en')->assertOk()->assertJsonPath('data.locale', 'en');

    // English text elsewhere in the version, but no English scene: the slide is incomplete.
    $half = saveLessonVia($this, $saved['id'], o15Document([...$saved, 'version' => $saved['version']], ['primary' => [sceneSlideInput($this->scene)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]))->assertOk()->json('data');

    expect($half['problems'])->toBe([['code' => 'english_incomplete', 'slide_id' => $half['slides']['primary'][0]['id'], 'variant' => 'primary']]);

    $this->getJson(lessonPath($saved['id'], 'preview').'?locale=en')->assertOk()->assertJsonPath('data.locale', 'bn');
});

it('reports a stored English row without a Bangla row like any slide', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [
        sceneSlideInput($this->scene, null, ['translations' => ['bn' => null, 'en' => sceneRowInput($this->sceneEn)]]),
    ]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]))->assertOk()->json('data');

    expect($saved['problems'])->toBe([['code' => 'slide_alt_missing', 'variant' => 'primary', 'slide_id' => $saved['slides']['primary'][0]['id'], 'locale' => 'bn']]);
});

it('refuses a scene slide that breaks the rules of its row, at the field and with its message', function (callable $slide, string $path, string $message) {
    $context = ['scene' => $this->scene, 'english' => $this->sceneEn, 'bn' => o15Ids($this->bn), 'audio' => $this->audio->id];

    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['real_life' => $slide($context)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$path => __($message)]);

    expect(DB::table('content_slides')->count())->toBe(0);
})->with([
    'no scene' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['scene' => null]), 'en' => null]])], 'slides.real_life.0.translations.bn.scene', 'content.validation.scene_missing'],
    'no scene key at all' => [function (array $c) {
        $row = sceneRowInput($c['scene']);
        unset($row['scene']);

        return [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => $row, 'en' => null]])];
    }, 'slides.real_life.0.translations.bn.scene', 'content.validation.scene_missing'],
    'a scene on a picture slide' => [fn (array $c) => [slideInput($c['bn'][0], 'image', ['translations' => ['bn' => ['visual_media_id' => $c['bn'][0], 'alt' => 'ছবি', 'caption' => null, 'transcript' => null, 'audio_media_id' => null, 'scene' => $c['scene']], 'en' => null]])], 'slides.real_life.0.translations.bn.scene', 'content.validation.scene_not_here'],
    'a hold time' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['hold_seconds' => 8])], 'slides.real_life.0.hold_seconds', 'content.validation.scene_no_timing'],
    'a loop' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['loop' => true])], 'slides.real_life.0.loop', 'content.validation.scene_no_timing'],
    'a still frame' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['still_frame' => 'first'])], 'slides.real_life.0.still_frame', 'content.validation.scene_no_timing'],
    'a caption' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['caption' => 'শিরোনাম']), 'en' => null]])], 'slides.real_life.0.translations.bn.caption', 'content.validation.scene_row_plain'],
    'a transcript' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['transcript' => 'লেখা']), 'en' => null]])], 'slides.real_life.0.translations.bn.transcript', 'content.validation.scene_row_plain'],
    'a narration' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['audio_media_id' => $c['audio']]), 'en' => null]])], 'slides.real_life.0.translations.bn.audio_media_id', 'content.validation.scene_row_plain'],
    'a poster that is not the start picture' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['visual_media_id' => $c['bn'][2]]), 'en' => null]])], 'slides.real_life.0.translations.bn.visual_media_id', 'content.validation.scene_poster_mismatch'],
    'an alt text of its own' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['alt' => 'অন্য একটি বর্ণনা']), 'en' => null]])], 'slides.real_life.0.translations.bn.alt', 'content.validation.scene_alt_mismatch'],
    'no alt text' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['alt' => null]), 'en' => null]])], 'slides.real_life.0.translations.bn.alt', 'content.validation.scene_alt_mismatch'],
    'an alt text longer than the scene\'s cut' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene'], ['alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক? ও আরও']), 'en' => null]])], 'slides.real_life.0.translations.bn.alt', 'content.validation.scene_alt_mismatch'],
    'a second slide in the variant' => [fn (array $c) => [sceneSlideInput($c['scene']), slideInput($c['bn'][1])], 'slides.real_life', 'content.validation.scene_alone'],
    'a picture slide before the scene' => [fn (array $c) => [slideInput($c['bn'][1]), sceneSlideInput($c['scene'])], 'slides.real_life', 'content.validation.scene_alone'],
    'a picture slide between two scenes' => [fn (array $c) => [sceneSlideInput($c['scene']), slideInput($c['bn'][1]), sceneSlideInput($c['scene'])], 'slides.real_life', 'content.validation.scene_alone'],
    'a second scene in the variant' => [fn (array $c) => [sceneSlideInput($c['scene']), sceneSlideInput($c['scene'])], 'slides.real_life', 'content.validation.scene_alone'],
    'an English row without a scene' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene']), 'en' => sceneRowInput($c['english'], ['scene' => null])]])], 'slides.real_life.0.translations.en.scene', 'content.validation.scene_missing'],
    'an English poster that is not its start picture' => [fn (array $c) => [sceneSlideInput($c['scene'], null, ['translations' => ['bn' => sceneRowInput($c['scene']), 'en' => sceneRowInput($c['english'], ['visual_media_id' => $c['bn'][0]])]])], 'slides.real_life.0.translations.en.visual_media_id', 'content.validation.scene_poster_mismatch'],
]);

it('refuses a scene that breaks the format, at its path inside the scene', function (callable $break, string $path, string $message, array $replace = []) {
    $broken = $break($this->scene);
    $slide = sceneSlideInput($this->scene, null, ['translations' => ['bn' => sceneRowInput($this->scene, ['scene' => $broken]), 'en' => null]]);

    // The message is the one of the code with its numbers filled in (Bangla messages carry Bengali digits).
    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['real_life' => [$slide]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["slides.real_life.0.translations.bn.scene{$path}" => __($message, $replace)]);

    expect(DB::table('content_slides')->count())->toBe(0);
})->with([
    'an unknown key in the scene' => [function (array $s) {
        $s['autoplay'] = true;

        return $s;
    }, '.autoplay', 'content.validation.scene_unknown_key'],
    'an unknown key in a hotspot' => [function (array $s) {
        $s['slides'][0]['hotspots'][0]['href'] = 'https://example.com';

        return $s;
    }, '.slides.0.hotspots.0.href', 'content.validation.scene_unknown_key'],
    'another version' => [function (array $s) {
        $s['v'] = 2;

        return $s;
    }, '.v', 'content.validation.scene_version'],
    'a jump to a slide that is not there' => [function (array $s) {
        $s['slides'][0]['hotspots'][0]['jump']['to'] = 'nowhere';

        return $s;
    }, '.slides.0.hotspots.0.jump.to', 'content.validation.scene_jump_unknown'],
    'a start slide that is not there' => [function (array $s) {
        $s['start'] = 's7';

        return $s;
    }, '.start', 'content.validation.scene_start_unknown'],
    'a step on a layer of another slide' => [function (array $s) {
        $s['slides'][0]['hotspots'][1]['steps'][0]['layer'] = 'l9';

        return $s;
    }, '.slides.0.hotspots.1.steps.0.layer', 'content.validation.scene_layer_unknown'],
    'a slide key used twice' => [function (array $s) {
        $s['slides'][1]['key'] = 's1';

        return $s;
    }, '.slides.1.key', 'content.validation.scene_key_duplicate'],
    'a picture that is a web address' => [function (array $s) {
        $s['slides'][0]['base'] = 'https://example.com/slide.png';

        return $s;
    }, '.slides.0.base', 'content.validation.scene_media_ref'],
    'html in a label' => [function (array $s) {
        $s['slides'][0]['hotspots'][0]['label'] = '<b>৭৭৮</b>';

        return $s;
    }, '.slides.0.hotspots.0.label', 'content.validation.scene_text_markup'],
    'a hotspot that does nothing' => [function (array $s) {
        $s['slides'][0]['hotspots'][1]['steps'] = [];

        return $s;
    }, '.slides.0.hotspots.1', 'content.validation.scene_hotspot_inert'],
    'a fade whose offsets go back' => [function (array $s) {
        $s['slides'][1]['animations'][0]['effect']['keyframes'] = [[0.6, 1], [0.2, 0]];

        return $s;
    }, '.slides.1.animations.0.effect.keyframes.1.0', 'content.validation.scene_offsets_order'],
    'a box far outside the slide' => [function (array $s) {
        $s['slides'][0]['layers'][0]['x'] = -200;

        return $s;
    }, '.slides.0.layers.0', 'content.validation.scene_box_outside', ['max' => 64]],
    'an empty slide description' => [function (array $s) {
        $s['slides'][1]['alt'] = '';

        return $s;
    }, '.slides.1.alt', 'content.validation.scene_alt_empty'],
    'a scene that is a list' => [fn (array $s) => array_values($s), '', 'content.validation.scene_shape'],
]);

it('measures a scene against its limits and refuses one more', function (callable $grow, string $path, string $message, array $replace = []) {
    $scene = $grow($this->scene);
    $slide = sceneSlideInput($this->scene, null, ['translations' => ['bn' => sceneRowInput($this->scene, ['scene' => $scene]), 'en' => null]]);

    // The limit named in the message is the real one, not a placeholder.
    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['real_life' => [$slide]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["slides.real_life.0.translations.bn.scene{$path}" => __($message, $replace)]);
})->with([
    '41 slides' => [function (array $s) {
        foreach (range(3, 41) as $n) {
            $s['slides'][] = [...$s['slides'][1], 'key' => "s{$n}", 'layers' => [], 'hotspots' => [], 'animations' => [], 'onEnter' => []];
        }

        return $s;
    }, '.slides', 'content.validation.scene_limit_slides', ['max' => 40]],
    '13 layers on a slide' => [function (array $s) {
        foreach (range(2, 13) as $n) {
            $s['slides'][0]['layers'][] = [...$s['slides'][0]['layers'][0], 'key' => "l{$n}"];
        }

        return $s;
    }, '.slides.0.layers', 'content.validation.scene_limit_layers', ['max' => 12]],
    '25 hotspots on a slide' => [function (array $s) {
        foreach (range(3, 25) as $n) {
            $s['slides'][0]['hotspots'][] = [...$s['slides'][0]['hotspots'][0], 'key' => "h{$n}"];
        }

        return $s;
    }, '.slides.0.hotspots', 'content.validation.scene_limit_hotspots', ['max' => 24]],
    '17 steps on a hotspot' => [function (array $s) {
        $s['slides'][0]['hotspots'][1]['steps'] = array_fill(0, 17, ['at' => 0, 'op' => 'show', 'layer' => 'l1']);

        return $s;
    }, '.slides.0.hotspots.1.steps', 'content.validation.scene_limit_steps', ['max' => 16]],
    '9 fade steps' => [function (array $s) {
        $s['slides'][1]['animations'][0]['effect']['keyframes'] = array_map(fn (int $i): array => [$i / 10, 0.5], range(0, 8));

        return $s;
    }, '.slides.1.animations.0.effect.keyframes', 'content.validation.scene_limit_keyframes', ['max' => 8]],
    '151 pictures' => [function (array $s) {
        // 13 slides of 12 pictures and one with 3 more: 156 pictures.
        $s['slides'] = [];

        foreach (range(1, 14) as $n) {
            $slide = [...sceneFixture(array_map(fn (int $i): string => '01j'.str_pad((string) ($n * 100 + $i), 23, '0', STR_PAD_LEFT), [1, 2, 3, 4]))['slides'][0], 'key' => "s{$n}", 'hotspots' => [], 'animations' => [], 'layers' => []];

            foreach (range(1, 11) as $l) {
                $slide['layers'][] = ['key' => "l{$l}", 'media' => '01j'.str_pad((string) ($n * 100 + 10 + $l), 23, '0', STR_PAD_LEFT), 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => null, 'hidden' => false];
            }

            $s['slides'][] = $slide;
        }

        $s['start'] = 's1';

        return $s;
    }, '.slides', 'content.validation.scene_limit_media', ['max' => 150]],
    'a scene over 200 KiB' => [fn (array $s) => sceneOfBytes($s, SceneValidator::JSON_BYTES_MAX + 1), '', 'content.validation.scene_limit_bytes', ['max' => SceneValidator::JSON_BYTES_MAX]],
    '33 on-enter steps' => [function (array $s) {
        $s['slides'][1]['onEnter'] = array_fill(0, 33, ['at' => 0, 'op' => 'hide', 'layer' => 'l9']);

        return $s;
    }, '.slides.1.onEnter', 'content.validation.scene_limit_steps', ['max' => 32]],
]);

it('accepts a scene of 40 slides and of 150 distinct pictures when the pictures exist', function () {
    $assets = array_map(fn (): MediaAsset => mediaAssetFor($this->author, MediaKind::Image), range(1, 150));
    $ids = o15Ids($assets);
    $scene = ['v' => 1, 'size' => ['w' => 1280, 'h' => 720], 'start' => 's1', 'slides' => []];
    $next = 0;

    foreach (range(1, 40) as $n) {
        $slide = ['key' => "s{$n}", 'alt' => "স্লাইড {$n}", 'altAuto' => true, 'base' => $ids[$next++], 'layers' => [], 'hotspots' => [], 'animations' => [], 'onEnter' => []];

        // 40 bases and 110 layer pictures: ten slides carry 11 layers each, no slide more than 12.
        foreach (range(1, $n <= 10 ? 11 : 0) as $l) {
            if ($n <= 10) {
                $slide['layers'][] = ['key' => "l{$l}", 'media' => $ids[$next++], 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => null, 'hidden' => true];
            }
        }

        $slide['hotspots'][] = ['key' => 'h1', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => 'পরের', 'jump' => ['rel' => 'next'], 'steps' => [], 'layer' => null];
        $scene['slides'][] = $slide;
    }

    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($scene)]]))->assertOk()->json('data');

    expect($next)->toBe(150)
        ->and($saved['slides']['primary'][0]['translations']['bn']['scene']['slides'])->toHaveCount(40)
        ->and(array_column($saved['media'], 'id'))->toEqualCanonicalizing($ids);
});

it('refuses scene pictures that are missing, not stored or not images, naming the field', function (callable $pick, string $field, string $which) {
    $uploading = mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading]);
    $lottie = lottieMediaFor($this->author);
    $ids = ['audio' => $this->audio->id, 'lottie' => $lottie->id, 'uploading' => $uploading->id, 'missing' => newUlid()];
    $scene = $this->scene;
    [$english, $path] = $pick($scene, $this->sceneEn, $ids);
    $slide = sceneSlideInput($english === null ? $scene : $scene, $english);

    // The picture of another scene row, or of the same scene, is replaced; the poster pictures stay valid.
    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$path($slide)]]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'media.unavailable')
        ->assertJsonPath('media_id', $ids[$which])
        ->assertJsonPath('field', $field);

    expect(DB::table('content_slides')->count())->toBe(0);
})->with([
    'a missing layer picture' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][0]['layers'][0]['media'] = $ids['missing'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.scene.slides.0.layers.0.media', 'missing'],
    'a missing base picture of the second slide' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][1]['base'] = $ids['missing'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.scene.slides.1.base', 'missing'],
    'a layer picture still uploading' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][1]['layers'][0]['media'] = $ids['uploading'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.scene.slides.1.layers.0.media', 'uploading'],
    'audio as a layer picture' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][0]['layers'][0]['media'] = $ids['audio'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.scene.slides.0.layers.0.media', 'audio'],
    'a Lottie as a layer picture' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][0]['layers'][0]['media'] = $ids['lottie'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.scene.slides.0.layers.0.media', 'lottie'],
    'a poster that is missing' => [function (array $scene, array $english, array $ids) {
        return [null, function (array $slide) use ($ids): array {
            $slide['translations']['bn']['scene']['slides'][0]['base'] = $ids['missing'];
            $slide['translations']['bn']['visual_media_id'] = $ids['missing'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.bn.visual_media_id', 'missing'],
    'an English layer picture that is missing' => [function (array $scene, array $english, array $ids) {
        return [$english, function (array $slide) use ($ids): array {
            $slide['translations']['en']['scene']['slides'][1]['layers'][0]['media'] = $ids['missing'];

            return $slide;
        }];
    }, 'slides.primary.0.translations.en.scene.slides.1.layers.0.media', 'missing'],
]);

it('counts a scene as one slide in the limits of 30 per variant and 60 per version', function () {
    $many = fn (int $count): array => array_map(fn (): array => slideInput($this->bn[0]->id), range(1, $count));
    $scene = fn (): array => sceneSlideInput($this->scene);

    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$scene()], 'drawing' => $many(30), 'real_life' => $many(30)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides' => __('validation.max.array', ['attribute' => __('content.fields.slides'), 'max' => 60])]);

    // 1 (a scene of two slides) + 30 + 29 = 60.
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$scene()], 'drawing' => $many(30), 'real_life' => $many(29)]))->assertOk()->json('data');

    expect(DB::table('content_slides')->count())->toBe(60)
        // The audit event keeps its properties as one JSON document: read through the model, a scene counts as one slide.
        ->and(AuditLog::query()->where('event', 'content_version.saved')->where('subject_id', $saved['id'])->orderBy('id')->get()->pluck('properties.slide_count')->all())->toBe([60]);
});

it('applies the deck rules of the variants to scene variants', function () {
    // A small-steps scene of two slides is a deck of two steps; a scene of one slide is not.
    $two = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)], 'small_steps' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');

    expect($two['problems'])->toBe([]);

    $one = $this->scene;
    $one['slides'] = [$one['slides'][0]];
    $one['slides'][0]['hotspots'][0]['jump'] = ['end' => true];
    $short = saveLessonVia($this, $two['id'], o15Document($two, ['primary' => [sceneSlideInput($this->scene)], 'small_steps' => [sceneSlideInput($one)]]))->assertOk()->json('data');

    expect($short['problems'])->toBe([['code' => 'variant_requirement_unmet', 'variant' => 'small_steps']]);

    // A scene is a deck and needs no hold time.
    expect(lessonProblemCodes($short))->not->toContain('slide_hold_missing');
});

it('reports a stored scene that no longer follows the rules as a submit problem', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $slideId = $saved['slides']['primary'][0]['id'];
    $broken = $this->scene;
    $broken['slides'][0]['hotspots'][0]['jump']['to'] = 'nowhere';
    DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($broken, JSON_UNESCAPED_UNICODE)]);

    $detail = $this->getJson(lessonPath($saved['id']))->assertOk()->json('data');

    expect($detail['problems'])->toBe([['code' => 'scene_invalid', 'variant' => 'primary', 'slide_id' => $slideId, 'locale' => 'bn', 'reason' => 'jump_unknown']]);

    $this->postJson(lessonPath($saved['id'], 'submit'), ['version' => $detail['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->assertJsonPath('problems.0.code', 'scene_invalid')
        ->assertJsonPath('problems.0.reason', 'jump_unknown');

    // The poster and the alt text of a stored row are re-checked too.
    DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($this->scene, JSON_UNESCAPED_UNICODE), 'alt' => 'বদলে গেছে']);
    $alt = $this->getJson(lessonPath($saved['id']))->assertOk()->json('data.problems');

    expect($alt)->toBe([['code' => 'scene_invalid', 'variant' => 'primary', 'slide_id' => $slideId, 'locale' => 'bn', 'reason' => 'alt']]);

    DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?', 'visual_media_id' => $this->bn[1]->id]);
    $poster = $this->getJson(lessonPath($saved['id']))->assertOk()->json('data.problems');

    expect($poster[0]['reason'])->toBe('poster');
});

it('submits and publishes a scene lesson, with the pictures part of the hash and of the media closure', function () {
    $document = o15Document($this->detail, ['primary' => [sceneSlideInput($this->scene, $this->sceneEn)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $inReview = lessonInReviewVia($this, $this->author, $this->outline, $document);
    $version = ContentVersion::query()->findOrFail($inReview['id']);
    $snapshot = ContentSnapshot::load($version);

    expect($inReview['status'])->toBe('in_review')
        ->and($inReview['document_sha256'])->toBe(ContentDocumentHash::forVersion($version, $snapshot))
        ->and(ContentSnapshot::mediaIds($snapshot))->toEqualCanonicalizing([...o15Ids($this->bn), ...o15Ids($this->en)]);

    // The canonical document holds the scene and its pictures' hashes, and the hash is a function of both.
    $translation = ContentDocumentHash::document([
        'content_id' => $version->content_id, 'version_number' => 1, 'kind' => 'lesson', 'anchor' => 'topic', 'curriculum_version_id' => 'cv', 'curriculum_topic_id' => 't',
        'curriculum_exercise_id' => null, 'page_start' => null, 'page_end' => null, 'estimated_minutes' => null, ...$snapshot, 'media' => MediaAsset::query()->pluck('sha256', 'id')->all(),
    ])['slides']['primary'][0]['translations']['bn'];

    expect(array_keys($translation))->toBe(['visual', 'alt', 'caption', 'transcript', 'audio', 'scene', 'scene_media'])
        ->and(array_column($translation['scene_media'], 'media_id'))->toBe((function (array $ids): array {
            sort($ids, SORT_STRING);

            return $ids;
        })(o15Ids($this->bn)))
        ->and(o15Canon($translation['scene']))->toBe(o15Canon($this->scene));

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->json('data');

    expect($published['status'])->toBe('published')
        ->and($published['document_sha256'])->toBe($inReview['document_sha256']);
});

it('freezes a scene and its pictures at submit: publish refuses a later change', function (callable $change) {
    $document = o15Document($this->detail, ['primary' => [sceneSlideInput($this->scene)]]);
    $inReview = lessonInReviewVia($this, $this->author, $this->outline, $document);
    $slideId = $inReview['slides']['primary'][0]['id'];

    $change($slideId, $this);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.document_changed');

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review');
})->with([
    'a hotspot label' => [function (string $slideId, $test) {
        $scene = $test->scene;
        $scene['slides'][0]['hotspots'][0]['label'] = 'বদলে গেছে';
        DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($scene, JSON_UNESCAPED_UNICODE)]);
    }],
    'a jump' => [function (string $slideId, $test) {
        $scene = $test->scene;
        $scene['slides'][0]['hotspots'][0]['jump'] = ['end' => true];
        DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($scene, JSON_UNESCAPED_UNICODE)]);
    }],
    'a layer picture swapped for another' => [function (string $slideId, $test) {
        $scene = $test->scene;
        $scene['slides'][0]['layers'][0]['media'] = $test->en[0]->id;
        DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($scene, JSON_UNESCAPED_UNICODE)]);
    }],
    'the bytes of a layer picture' => [fn (string $slideId, $test) => DB::table('media_assets')->where('id', $test->bn[1]->id)->update(['sha256' => str_repeat('c', 64)])],
    'the bytes of the second slide\'s picture' => [fn (string $slideId, $test) => DB::table('media_assets')->where('id', $test->bn[2]->id)->update(['sha256' => str_repeat('d', 64)])],
]);

it('hashes a scene by its content and its pictures, not by the order of its keys', function () {
    $sha = fn (array $scene, ?array $sha256 = null): string => ContentDocumentHash::hash([
        'content_id' => 'c', 'version_number' => 1, 'kind' => 'lesson', 'anchor' => 'topic', 'curriculum_version_id' => 'cv', 'curriculum_topic_id' => 't',
        'curriculum_exercise_id' => null, 'page_start' => null, 'page_end' => null, 'estimated_minutes' => null,
        'title' => ['bn' => 'ক', 'en' => null], 'summary' => ['bn' => null, 'en' => null], 'concepts' => [],
        'variants' => array_fill_keys(['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'], []),
        'slides' => ['primary' => [[
            'id' => 'row', 'lineage_id' => 'l', 'position' => 1, 'type' => 'scene', 'hold_seconds' => null, 'loop' => false, 'still_frame' => null,
            'translations' => ['bn' => ['visual_media_id' => $scene['slides'][0]['base'], 'alt' => 'ক', 'caption' => null, 'transcript' => null, 'audio_media_id' => null, 'scene' => $scene], 'en' => null],
        ]], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []],
        'media' => $sha256 ?? array_fill_keys(o15Ids($this->bn), str_repeat('a', 64)),
    ]);
    $reordered = array_reverse($this->scene, true);
    $reordered['slides'][0] = array_reverse($reordered['slides'][0], true);
    $changed = $this->scene;
    $changed['slides'][0]['hotspots'][0]['x'] = 221;
    $swapped = array_fill_keys(o15Ids($this->bn), str_repeat('a', 64));
    $swapped[$this->bn[1]->id] = str_repeat('b', 64);

    expect($sha($this->scene))->toMatch('/^[0-9a-f]{64}$/')
        ->and($sha($reordered))->toBe($sha($this->scene))
        ->and($sha($changed))->not->toBe($sha($this->scene))
        ->and($sha($this->scene, $swapped))->not->toBe($sha($this->scene));
});

it('copies a published scene lesson into a new version with the same lineage and scene', function () {
    $document = o15Document($this->detail, ['primary' => [sceneSlideInput($this->scene, $this->sceneEn)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, $document);

    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions")->assertCreated()->json('data');
    $from = $published['slides']['primary'][0];
    $to = $next['slides']['primary'][0];

    expect($to['id'])->not->toBe($from['id'])
        ->and($to['lineage_id'])->toBe($from['lineage_id'])
        ->and($to['type'])->toBe('scene')
        ->and($to['hold_seconds'])->toBeNull()
        ->and(o15Canon($to['translations']))->toBe(o15Canon($from['translations']))
        ->and(o15Canon($to['translations']['en']['scene']))->toBe(o15Canon($this->sceneEn))
        ->and(array_column($next['media'], 'id'))->toEqualCanonicalizing(array_column($published['media'], 'id'))
        ->and(DB::table('content_slide_translations')->whereNotNull('scene')->count())->toBe(4);

    // The copy is a draft that can be saved unchanged, and saved again it is the same.
    $resaved = saveLessonVia($this, $next['id'], [...lessonDocumentFrom($next), 'slides' => slidesFrom($next)])->assertOk()->json('data');

    expect(o15Canon($resaved['slides']))->toBe(o15Canon($next['slides']));
});

it('refuses to change the type of a kept slide into or out of a scene', function () {
    $picture = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['drawing' => [slideInput($this->bn[0]->id)]]))->assertOk()->json('data');
    $input = slidesFrom($picture);
    $input['drawing'][0] = [...sceneSlideInput($this->scene), 'id' => $input['drawing'][0]['id']];

    saveLessonVia($this, $picture['id'], [...lessonDocumentFrom($picture), 'slides' => $input])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.drawing.0.type' => __('content.validation.slide_type_changed')]);

    $scene = saveLessonVia($this, $picture['id'], o15Document($picture, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $back = slidesFrom($scene);
    $back['primary'][0] = slideInput($this->bn[0]->id, 'image', ['id' => $back['primary'][0]['id']]);

    saveLessonVia($this, $scene['id'], [...lessonDocumentFrom($scene), 'slides' => $back])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.type' => __('content.validation.slide_type_changed')]);
});

it('does not trip the generic document shape limits with a deep, wide scene, but still applies them elsewhere', function () {
    // Scenes nest deeper than the generic 10 levels and have lists longer than 20; elsewhere those limits hold.
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');

    expect($saved['slides']['primary'][0]['translations']['bn']['scene']['slides'][1]['animations'][0]['effect']['keyframes'])->toHaveCount(4);

    $document = o15Document($this->draft, ['primary' => [slideInput($this->bn[0]->id)]]);
    $document['slides']['primary'][0]['translations']['bn']['extra'] = ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => 1]]]]]];

    // The generic check names the node where the 10 levels are exceeded: the root counts as 1, so `d` is level 11.
    saveLessonVia($this, $this->draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.extra.a.b.c.d' => __('curriculum.validation.too_deep')]);

    // A list longer than the generic 20 entries is refused where it lies.
    $document = o15Document($this->draft, ['primary' => [slideInput($this->bn[0]->id)]]);
    $document['slides']['primary'][0]['translations']['bn']['alt'] = ['x' => array_fill(0, 25, 1)];

    saveLessonVia($this, $this->draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.alt.x']);
});

/**
 * The DeliveredMedia of an asset with a URL.
 *
 * @return array<string, mixed>
 */
function o15Delivered(MediaAsset $asset, string $url): array
{
    return [
        'id' => $asset->id, 'kind' => $asset->kind->value, 'mime_type' => $asset->mime_type, 'size_bytes' => $asset->size_bytes,
        'width' => $asset->width, 'height' => $asset->height, 'duration_ms' => $asset->duration_ms, 'url' => $url,
    ];
}

/**
 * A bilingual scene lesson, published, with its pictures on the fake disk, and the institute whose admin and
 * teacher read it in the library.
 *
 * @return array<string, mixed>
 */
function o15PublishedInLibrary(mixed $test): array
{
    Storage::fake('institute_documents');

    $unrelated = mediaAssetFor($test->author, MediaKind::Image);

    foreach ([...$test->bn, ...$test->en, $unrelated] as $asset) {
        Storage::disk('content_media')->put($asset->storage_path, 'webp-bytes');
    }

    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $maths = classSubjectFor($class, $admin, 'mathematics');
    [$teacher, $membership] = instructorMember($institute);
    $assignment = assignmentFor($section, $maths, $membership, $admin, ['status' => InstructorAssignmentStatus::Active]);
    $document = o15Document($test->detail, ['primary' => [sceneSlideInput($test->scene, $test->sceneEn)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);

    return [
        'published' => publishedLessonVia($test, $test->author, $test->reviewer, $test->outline, $document),
        'institute' => $institute, 'admin' => $admin, 'teacher' => $teacher, 'assignment' => $assignment, 'maths' => $maths, 'unrelated' => $unrelated,
    ];
}

it('delivers a scene as one slide with its pictures resolved, in the preview, in Bangla and in English', function () {
    $published = o15PublishedInLibrary($this)['published'];
    $lineage = $published['slides']['primary'][0]['lineage_id'];
    $studio = fn (MediaAsset $asset): string => "/api/v1/admin/media/{$asset->id}/file";

    actAs($this, $this->author);
    $bangla = $this->getJson(lessonPath($published['id'], 'preview').'?locale=bn')->assertOk()->json('data');
    $deck = $bangla['variants'][0]['deck'];
    $slide = $deck['slides'][0];

    expect($bangla['variants'])->toHaveCount(1)
        ->and($bangla['variants'][0]['blocks'])->toBe([])
        ->and($deck['source'])->toBe('slides')
        ->and($deck['slides'])->toHaveCount(1)
        ->and(array_keys($slide))->toBe(['kind', 'index', 'key', 'hold_ms', 'alt', 'scene'])
        ->and($slide)->toMatchArray(['kind' => 'scene', 'index' => 1, 'key' => $lineage, 'hold_ms' => 0, 'alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?'])
        ->and(array_keys($slide['scene']))->toBe(['v', 'size', 'start', 'slides', 'media'])
        ->and(o15Canon(Arr::except($slide['scene'], 'media')))->toBe(o15Canon($this->scene))
        ->and(array_keys($slide['scene']['media']))->toEqualCanonicalizing(o15Ids($this->bn));

    foreach ($this->bn as $asset) {
        expect($slide['scene']['media'][$asset->id])->toBe(o15Delivered($asset, $studio($asset)));
    }

    $english = $this->getJson(lessonPath($published['id'], 'preview').'?locale=en')->assertOk()->json('data');
    $slide = $english['variants'][0]['deck']['slides'][0];

    expect($english['locale'])->toBe('en')
        ->and($slide)->toMatchArray(['kind' => 'scene', 'key' => $lineage, 'hold_ms' => 0, 'alt' => 'First slide: which number is right?'])
        ->and(o15Canon(Arr::except($slide['scene'], 'media')))->toBe(o15Canon($this->sceneEn))
        ->and(array_keys($slide['scene']['media']))->toEqualCanonicalizing(o15Ids($this->en));
});

it('delivers a scene in both library lessons with library URLs and streams its pictures, and no other', function () {
    ['published' => $published, 'institute' => $institute, 'admin' => $admin, 'teacher' => $teacher, 'assignment' => $assignment, 'maths' => $maths, 'unrelated' => $unrelated] = o15PublishedInLibrary($this);
    $content = $published['content_id'];
    $adminMedia = fn (MediaAsset $asset): string => "/api/v1/institutes/{$institute->id}/content-library/class-subjects/{$maths->id}/lessons/{$content}/media/{$asset->id}";
    $teacherMedia = fn (MediaAsset $asset): string => "/api/v1/institutes/{$institute->id}/my-classes/{$assignment->id}/lessons/{$content}/media/{$asset->id}";

    actAs($this, $admin);
    $library = $this->getJson(institutePath($institute, "/content-library/class-subjects/{$maths->id}/lessons/{$content}"))->assertOk()->json('data');
    $slide = $library['variants'][0]['deck']['slides'][0];

    expect($slide['kind'])->toBe('scene')
        ->and($slide['hold_ms'])->toBe(0)
        ->and(o15Canon(Arr::except($slide['scene'], 'media')))->toBe(o15Canon($this->scene))
        ->and(array_keys($slide['scene']['media']))->toEqualCanonicalizing(o15Ids($this->bn));

    foreach ($this->bn as $asset) {
        expect($slide['scene']['media'][$asset->id])->toBe(o15Delivered($asset, $adminMedia($asset)));
        $this->get($adminMedia($asset))->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // The English pictures belong to the version too; a picture of no scene of it does not.
    $this->get($adminMedia($this->en[3]))->assertOk();
    $this->get($adminMedia($unrelated))->assertNotFound();

    actAs($this, $teacher);
    $mine = $this->getJson(institutePath($institute, "/my-classes/{$assignment->id}/lessons/{$content}"))->assertOk()->json('data');
    $slide = $mine['variants'][0]['deck']['slides'][0];

    expect($slide['kind'])->toBe('scene')
        ->and(o15Canon(Arr::except($slide['scene'], 'media')))->toBe(o15Canon($this->scene));

    foreach ($this->bn as $asset) {
        expect($slide['scene']['media'][$asset->id]['url'])->toBe($teacherMedia($asset));
        $this->get($teacherMedia($asset))->assertOk();
    }

    $this->get($teacherMedia($unrelated))->assertNotFound();
});

it('leaves a scene out of the delivery when one of its pictures no longer exists', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $slideId = $saved['slides']['primary'][0]['id'];
    $broken = $this->scene;
    $broken['slides'][1]['layers'][0]['media'] = newUlid();
    DB::table('content_slide_translations')->where('content_slide_id', $slideId)->update(['scene' => json_encode($broken, JSON_UNESCAPED_UNICODE)]);

    $preview = $this->getJson(lessonPath($saved['id'], 'preview'))->assertOk()->json('data');

    expect($preview['variants'])->toBe([]);
});

// ——— What a real deck sends: long texts, a deck near the limit, awkward numbers, stale saves ———

it('saves a scene whose first slide has a 600-character description, with the row alt cut where the server cuts', function () {
    // Mixed Bangla and Latin, a vowel sign written in two parts (NFC joins them) and a CRLF, all inside the first 250 characters.
    $text = "প্রথম স্লাইড: কো\u{09C7}\u{09BE}ন সংখ্যাটি সঠিক?\r\n".str_repeat('গণিত math ', 60);
    $scene = $this->scene;
    $scene['slides'][0]['alt'] = mb_substr($text, 0, 600);
    $clean = (array) SceneValidator::validate($scene)->scene;
    $expected = mb_substr($clean['slides'][0]['alt'], 0, 250);

    expect(mb_strlen($clean['slides'][0]['alt']))->toBeGreaterThan(250)->toBeLessThanOrEqual(600)
        ->and(SceneValidator::altOf($clean))->toBe(trim($expected));

    // The row's alt text is the cut of the cleaned text; the scene keeps the whole description.
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($scene, null, ['translations' => ['bn' => sceneRowInput($scene, ['alt' => SceneValidator::altOf($clean)]), 'en' => null]])]]))
        ->assertOk()->json('data');
    $row = $saved['slides']['primary'][0]['translations']['bn'];

    expect($row['alt'])->toBe(SceneValidator::altOf($clean))
        ->and(mb_strlen($row['alt']))->toBeLessThanOrEqual(250)
        ->and($row['scene']['slides'][0]['alt'])->toBe($clean['slides'][0]['alt'])
        ->and(mb_strlen((string) DB::table('content_slide_translations')->value('alt')))->toBeLessThanOrEqual(250);

    // A row alt cut from the text as typed (the CRLF and the two-part vowel sign counted as they were typed) is not the server's cut.
    $raw = sceneRowInput($scene);

    expect($raw['alt'])->not->toBe(SceneValidator::altOf($clean));

    saveLessonVia($this, $saved['id'], o15Document($saved, ['primary' => [sceneSlideInput($scene, null, ['translations' => ['bn' => $raw, 'en' => null]])]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.alt' => __('content.validation.scene_alt_mismatch')]);
});

it('saves, reloads, submits and publishes a scene of 200 KiB in both languages', function () {
    $bn = sceneOfBytes($this->scene, SceneValidator::JSON_BYTES_MAX);
    $en = sceneOfBytes($this->sceneEn, SceneValidator::JSON_BYTES_MAX);
    $document = o15Document($this->detail, ['primary' => [sceneSlideInput($bn, $en)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);

    expect(strlen((string) json_encode($document)))->toBeGreaterThan(2 * SceneValidator::JSON_BYTES_MAX);

    $inReview = lessonInReviewVia($this, $this->author, $this->outline, $document);
    $translations = $inReview['slides']['primary'][0]['translations'];

    expect($inReview['problems'])->toBe([])
        ->and(o15Canon($translations['bn']['scene']))->toBe(o15Canon($bn))
        ->and(o15Canon($translations['en']['scene']))->toBe(o15Canon($en))
        ->and(strlen((string) json_encode($translations['bn']['scene'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))->toBe(SceneValidator::JSON_BYTES_MAX);

    // What is stored validates again, in both languages, as it is stored.
    foreach (DB::table('content_slide_translations')->pluck('scene') as $stored) {
        expect(SceneValidator::validate(json_decode((string) $stored, true))->ok())->toBeTrue();
    }

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->json('data');

    expect($published['status'])->toBe('published')
        ->and($published['document_sha256'])->toBe($inReview['document_sha256']);
});

it('keeps awkward numbers to 15 digits and then exactly, through save, reload and save again', function () {
    // MySQL's JSON column reads a number of more than 15 digits back one step off, so the server keeps 15 digits
    // (far below a pixel) and what is stored is what was validated: a deck saved again never drifts.
    $scene = $this->scene;
    $scene['slides'][0]['hotspots'][0]['x'] = 1 / 3;
    $scene['slides'][0]['hotspots'][0]['y'] = 123.45678901234567;
    $scene['slides'][0]['hotspots'][0]['w'] = (0.1 + 0.2) * 100;
    $scene['slides'][0]['layers'][0]['x'] = 4.000000000000001;
    $scene['slides'][0]['animations'][0]['effect']['by'] = [1.0000000000000002, 0.1 + 0.7];
    $scene['slides'][1]['animations'][0]['effect']['keyframes'] = [[0, 0.1], [1 / 7, 0.30000000000000004], [0.5, 1 / 3], [1, 0]];

    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($scene)]]))->assertOk()->json('data');
    $reloaded = $this->getJson(lessonPath($this->draft['id']))->assertOk()->json('data');
    $again = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($reloaded), 'slides' => slidesFrom($reloaded)])->assertOk()->json('data');

    foreach ([$saved, $reloaded, $again] as $body) {
        $stored = $body['slides']['primary'][0]['translations']['bn']['scene'];

        expect($stored['slides'][0]['hotspots'][0]['x'])->toBe(0.333333333333333)
            ->and($stored['slides'][0]['hotspots'][0]['y'])->toBe(123.456789012346)
            ->and($stored['slides'][0]['hotspots'][0]['w'])->toBe(30)
            ->and($stored['slides'][0]['layers'][0]['x'])->toBe(4)
            ->and($stored['slides'][0]['animations'][0]['effect']['by'])->toBe([1, 0.8])
            ->and($stored['slides'][1]['animations'][0]['effect']['keyframes'])->toBe([[0, 0.1], [0.142857142857143, 0.3], [0.5, 0.333333333333333], [1, 0]]);
    }

    expect(o15Canon($again['slides']))->toBe(o15Canon($saved['slides']));

    // Many numbers of every length: what comes back from the database is what the validator made of it.
    $many = $this->scene;
    mt_srand(15);

    foreach (range(0, 5) as $i) {
        $many['slides'][0]['hotspots'][] = ['key' => 'r'.$i, 'x' => mt_rand() / mt_getrandmax() * 1100, 'y' => mt_rand() / mt_getrandmax() * 600, 'w' => 4 + mt_rand() / mt_getrandmax() * 100, 'h' => 4 + mt_rand() / mt_getrandmax() * 100, 'label' => 'ক', 'jump' => ['rel' => 'next'], 'steps' => [], 'layer' => null];
    }

    $expected = (array) SceneValidator::validate($many)->scene;
    $stored = saveLessonVia($this, $saved['id'], o15Document($again, ['primary' => [sceneSlideInput($many)]]))->assertOk()->json('data.slides.primary.0.translations.bn.scene');

    expect(o15Canon($stored))->toBe(o15Canon($expected))
        ->and($stored['slides'][0]['hotspots'][7]['x'])->toBe($expected['slides'][0]['hotspots'][7]['x']);
});

it('leaves the stored scene untouched when a save is refused as stale', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $changed = $this->scene;
    $changed['slides'][1]['alt'] = 'অন্য একটি বর্ণনা';
    $stored = fn (): string => (string) DB::table('content_slide_translations')->where('content_slide_id', $saved['slides']['primary'][0]['id'])->value('scene');
    $before = $stored();

    // The version of the first draft is stale: the first save moved it on.
    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'version' => $saved['version'] - 1, 'slides' => slidesInput(['primary' => [[...slidesFrom($saved)['primary'][0], 'translations' => ['bn' => sceneRowInput($changed), 'en' => null]]]])])
        ->assertConflict()
        ->assertJsonPath('code', 'resource.conflict');

    expect($stored())->toBe($before)
        ->and(DB::table('content_slide_translations')->count())->toBe(1);
});

it('reports a stored English scene that no longer follows the rules, with the language', function () {
    $document = o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene, $this->sceneEn)]], ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $saved = saveLessonVia($this, $this->draft['id'], $document)->assertOk()->json('data');
    $slideId = $saved['slides']['primary'][0]['id'];

    expect($saved['problems'])->toBe([]);

    $broken = $this->sceneEn;
    $broken['slides'][0]['hotspots'][0]['jump']['to'] = 'nowhere';
    DB::table('content_slide_translations')->where('content_slide_id', $slideId)->where('locale', 'en')->update(['scene' => json_encode($broken, JSON_UNESCAPED_UNICODE)]);

    $detail = $this->getJson(lessonPath($saved['id']))->assertOk()->json('data');

    // Only the English row is wrong: the Bangla scene is still checked and still fine.
    expect($detail['problems'])->toBe([['code' => 'scene_invalid', 'variant' => 'primary', 'slide_id' => $slideId, 'locale' => 'en', 'reason' => 'jump_unknown']]);

    $this->postJson(lessonPath($saved['id'], 'submit'), ['version' => $detail['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->assertJsonPath('problems.0.locale', 'en')
        ->assertJsonPath('problems.0.reason', 'jump_unknown');
});

it('refuses a scene in a variant that has blocks, whatever the order of the document', function () {
    $blocks = [blockInput('paragraph', ['spans' => [['text' => 'লেখা', 'strong' => false]]])];

    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]], ['variants' => ['primary' => $blocks, 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary' => __('content.validation.variant_mixed')]);

    expect(DB::table('content_slides')->count())->toBe(0);
});

it('counts the slides of a scene against the length of a refresher', function () {
    $refresher = lessonDraftVia($this, $this->author, $this->outline, ['kind' => 'refresher', 'curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $deck = fn (int $slides): array => o15Document($refresher, ['primary' => [sceneSlideInput(sceneOfSlides($this->bn[0]->id, $slides))]], ['estimated_minutes' => 3]);

    // 12 slides are the most a refresher has, as pictures or as one scene; a scene counts as one slide only in the 30 and 60 limits.
    $twelve = saveLessonVia($this, $refresher['id'], $deck(12))->assertOk()->json('data');

    expect(lessonProblemCodes($twelve))->toBe([]);

    $thirteen = saveLessonVia($this, $refresher['id'], [...$deck(13), 'version' => $twelve['version']])->assertOk()->json('data');

    expect(lessonProblemCodes($thirteen))->toBe(['refresher_too_long']);
});

it('bounds a scene by its entries and its nesting before anything reads it, on any slide', function (callable $scene, string $type, string $message) {
    $input = $type === 'scene'
        ? sceneSlideInput($this->scene, null, ['translations' => ['bn' => sceneRowInput($this->scene, ['scene' => $scene()]), 'en' => null]])
        : slideInput($this->bn[0]->id, 'image', ['translations' => ['bn' => ['visual_media_id' => $this->bn[0]->id, 'alt' => 'ছবি', 'caption' => null, 'transcript' => null, 'audio_media_id' => null, 'scene' => $scene()], 'en' => null]]);

    $started = microtime(true);
    $response = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$input]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.scene' => __($message)]);

    // Refused by the shape check, before the rules flatten and walk the input: no other field of the document is named.
    expect(array_keys($response->json('errors')))->toBe(['slides.primary.0.translations.bn.scene'])
        ->and(microtime(true) - $started)->toBeLessThan(10)
        ->and(DB::table('content_slides')->count())->toBe(0);
})->with([
    'a scene on a picture slide with 50001 entries' => [fn () => array_fill(0, SceneValidator::NODES_MAX + 1, 0), 'image', 'curriculum.validation.too_many_entries'],
    'a scene on a scene slide with 50001 entries' => [fn () => array_fill(0, SceneValidator::NODES_MAX + 1, 0), 'scene', 'curriculum.validation.too_many_entries'],
    'a scene whose entries are spread over many lists' => [fn () => array_fill(0, 300, array_fill(0, 200, [1])), 'scene', 'curriculum.validation.too_many_entries'],
    'a scene nested 13 levels deep' => [function () {
        $node = [1];

        foreach (range(1, SceneValidator::DEPTH_MAX) as $_) {
            $node = ['a' => $node];
        }

        return $node;
    }, 'scene', 'curriculum.validation.too_deep'],
]);

it('lets a scene of 50000 entries through the shape check, to be judged by the scene validator', function () {
    // The bound is on entries and levels only: what is inside is the validator's to judge, here as not a scene.
    $slide = sceneSlideInput($this->scene, null, ['translations' => ['bn' => sceneRowInput($this->scene, ['scene' => array_fill(0, SceneValidator::NODES_MAX, 0)]), 'en' => null]]);

    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$slide]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.scene' => __('content.validation.scene_shape')]);
});

it('refuses a button on a layer the slide does not have, at its path', function () {
    $scene = $this->scene;
    $scene['slides'][1]['hotspots'][1]['layer'] = 'l1';
    $slide = sceneSlideInput($this->scene, null, ['translations' => ['bn' => sceneRowInput($this->scene, ['scene' => $scene]), 'en' => null]]);

    saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [$slide]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slides.primary.0.translations.bn.scene.slides.1.hotspots.1.layer' => __('content.validation.scene_layer_unknown')]);
});

it('keeps the layer a button sits on through save and reload', function () {
    $saved = saveLessonVia($this, $this->draft['id'], o15Document($this->draft, ['primary' => [sceneSlideInput($this->scene)]]))->assertOk()->json('data');
    $reloaded = $this->getJson(lessonPath($this->draft['id']))->assertOk()->json('data');

    foreach ([$saved, $reloaded] as $body) {
        $stored = $body['slides']['primary'][0]['translations']['bn']['scene'];

        expect($stored['slides'][1]['hotspots'][1]['layer'])->toBe('l9')
            ->and($stored['slides'][1]['hotspots'][0]['layer'])->toBeNull()
            ->and($stored['slides'][1]['animations'][1]['effect']['keyframes'])->toBe([[0, 0], [0.25, -4], [0.75, 4], [1, 0]]);
    }
});

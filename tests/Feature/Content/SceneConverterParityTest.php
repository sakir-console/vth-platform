<?php

/*
| The parity gate between the converter (the author's browser) and the
| server (owner decision O-16, docs/interactive-slides.md). The converter is
| TypeScript and checks itself with its own copy of the rules; this file runs
| what it really makes through the real SceneValidator, so that a rule one
| side changes alone is found by a test and not by an author whose deck does
| not save.
|
| Committed fixtures, written by the converter's tests (tests/Fixtures/scene):
|  - robot-mission.scene.json: the complete, resolved scene of the
|    robot-mission deck (media ids are fixed ULIDs);
|  - edge-cases.scene.json: a deck of the awkward cases (full-width signs, a
|    slide with no way forward, ...);
|  - motion-converted.scene.json: the deck of fast effects (flicker, shake,
|    dense steps) as the converter calms it, so the flash and shake rules of
|    the converter and of SceneMotion are proved on one real deck;
|  - text-cases.json: a list of {input, output}, texts before and after the
|    converter's text cleaning.
| A test skips, with a message, only while its fixture file does not exist.
*/

require_once __DIR__.'/../../Helpers/Scene.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Slides\SceneMedia;
use App\Modules\Content\Slides\SceneValidator;
use App\Support\Hashing\CanonicalJson;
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
});

/**
 * A fixture of the converter, decoded; null while the file does not exist.
 *
 * @return array<array-key, mixed>|null
 */
function converterFixture(string $name): ?array
{
    $path = dirname(__DIR__, 2).'/Fixtures/scene/'.$name;

    if (! is_file($path)) {
        return null;
    }

    // The converter's text cases hold a lone UTF-16 surrogate as an input (written as an escape), which PHP cannot
    // decode: it is read as U+FFFD. A surrogate that has its other half is left as it is.
    $json = (string) file_get_contents($path);
    $json = (string) preg_replace('/\\\\u[dD][89abAB][0-9a-fA-F]{2}(?!\\\\u[dD][c-fC-F][0-9a-fA-F]{2})/', '\\\\uFFFD', $json);
    $json = (string) preg_replace('/(?<!\\\\u[dD][89abAB][0-9a-fA-F]{2})\\\\u[dD][c-fC-F][0-9a-fA-F]{2}/', '\\\\uFFFD', $json);

    return (array) json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * A scene fixture of the converter (the file may hold the scene itself or `{scene: …}`); the test FAILS, with the
 * reason, when the file does not exist: a gate that skips itself would go green the day a fixture is deleted.
 *
 * @return array<string, mixed>
 */
function converterScene(string $name): array
{
    $fixture = converterFixture($name);

    if ($fixture === null) {
        test()->fail("tests/Fixtures/scene/{$name} is missing (the converter writes it: UPDATE_SCENE_FIXTURES=1 npx vitest run sceneParity).");
    }

    return (array) (isset($fixture['slides']) ? $fixture : ($fixture['scene'] ?? []));
}

/**
 * The {input, output} cases of the converter's text cleaning; the test fails while the file does not exist.
 *
 * @return list<array{input: string, output: string}>
 */
function converterTextCases(): array
{
    $fixture = converterFixture('text-cases.json');

    if ($fixture === null) {
        test()->fail('tests/Fixtures/scene/text-cases.json is missing (the converter writes it: UPDATE_SCENE_FIXTURES=1 npx vitest run sceneParity).');
    }

    return array_values((array) (isset($fixture['cases']) ? $fixture['cases'] : $fixture));
}

const CONVERTER_SCENES = [
    'the robot-mission deck' => ['robot-mission.scene.json'],
    'the deck of edge cases' => ['edge-cases.scene.json'],
    // The adversarial deck of flickering and shaking effects, after the converter calmed it (motion safety, D-248).
    'the calmed deck of fast effects' => ['motion-converted.scene.json'],
];

it('accepts the scene the converter makes from a deck, whole and unchanged in substance', function (string $file) {
    $scene = converterScene($file);
    $result = SceneValidator::validate($scene);

    expect($result->errors)->toBe([])
        ->and($scene['v'] ?? null)->toBe(SceneValidator::VERSION)
        ->and(count($scene['slides']))->toBeGreaterThanOrEqual(2);

    $clean = (array) $result->scene;

    // Nothing the converter made is dropped, renamed or reordered: the same keys, counts and jumps, slide by slide.
    $shape = fn (array $s): array => array_map(fn (array $slide): array => [
        $slide['key'], count($slide['layers']), count($slide['hotspots']), count($slide['animations']), count($slide['onEnter']),
        array_column($slide['hotspots'], 'jump'), array_column($slide['hotspots'], 'layer'), array_column($slide['layers'], 'hidden'),
    ], $s['slides']);
    $labels = fn (array $s): array => array_map(fn (array $slide): array => array_column($slide['hotspots'], 'label'), $s['slides']);

    expect($clean['start'])->toBe($scene['start'])
        ->and($clean['size'])->toBe($scene['size'])
        ->and($shape($clean))->toBe($shape($scene))
        // The texts the converter wrote need no cleaning by the server, so the client's row alt equals the server's.
        ->and(array_column($clean['slides'], 'alt'))->toBe(array_column($scene['slides'], 'alt'))
        ->and($labels($clean))->toBe($labels($scene))
        ->and(SceneValidator::altOf($scene))->toBe(SceneValidator::altOf($clean))
        // Media ids are stored in lower case.
        ->and(SceneValidator::posterOf($clean))->toBe(strtolower($scene['slides'][0]['base']));

    // What the server stores validates to itself, with every picture the scene names.
    expect(SceneValidator::validate($clean)->scene)->toBe($clean)
        ->and(SceneMedia::ids($clean))->toBe(array_map('strtolower', SceneMedia::ids($scene)))
        ->and(count(SceneMedia::ids($clean)))->toBeLessThanOrEqual(SceneValidator::MEDIA_MAX);
})->with(CONVERTER_SCENES);

it('saves the scene the converter makes from a deck as a scene row, and reads it back', function (string $file) {
    $scene = converterScene($file);
    $assets = [];

    // The fixture has fixed media ids; a deck is saved with the ids the uploads were given.
    foreach (SceneMedia::ids($scene) as $id) {
        $assets[$id] = mediaAssetFor($this->author, MediaKind::Image)->id;
    }

    $scene = (array) json_decode(strtr((string) json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $assets), true);
    $clean = (array) SceneValidator::validate($scene)->scene;
    $document = lessonDocument($this->draft, ['variants' => ['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []]]);
    $document['slides'] = slidesInput(['primary' => [sceneSlideInput($scene)]]);

    $saved = saveLessonVia($this, $this->draft['id'], $document)->assertOk()->json('data');
    $row = $saved['slides']['primary'][0]['translations']['bn'];

    expect($saved['problems'])->toBe([])
        ->and($saved['slides']['primary'][0]['type'])->toBe('scene')
        ->and($row['visual_media_id'])->toBe(SceneValidator::posterOf($clean))
        ->and($row['alt'])->toBe(SceneValidator::altOf($clean))
        ->and(mb_strlen((string) $row['alt']))->toBeLessThanOrEqual(250)
        ->and(CanonicalJson::encode($row['scene']))->toBe(CanonicalJson::encode($clean))
        ->and(array_column($saved['media'], 'id'))->toEqualCanonicalizing(SceneMedia::ids($clean))
        ->and(DB::table('content_slide_translations')->count())->toBe(1);

    // And once more, from what was stored: nothing drifts.
    $reloaded = $this->getJson(lessonPath($this->draft['id']))->assertOk()->json('data');
    $again = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($reloaded), 'slides' => slidesFrom($reloaded)])->assertOk()->json('data');

    expect(CanonicalJson::encode($again['slides']['primary'][0]['translations']['bn']['scene']))->toBe(CanonicalJson::encode($clean));
})->with(CONVERTER_SCENES);

it('accepts every text the converter makes as a hotspot name, a layer name and a slide description', function () {
    $cases = converterTextCases();
    $failures = [];

    expect($cases)->not->toBe([]);

    foreach ($cases as $index => $case) {
        $output = (string) $case['output'];

        // An empty result is never used as a text: the caller puts its fallback words in its place.
        if (trim($output) === '') {
            continue;
        }

        $problems = [];

        foreach (['slides.0.alt' => SceneValidator::ALT_MAX, 'slides.0.hotspots.0.label' => SceneValidator::LABEL_MAX, 'slides.0.layers.0.label' => SceneValidator::LABEL_MAX] as $path => $max) {
            // A name is fitted to its limit by the converter separately: only what fits is a name.
            if (mb_strlen($output) > $max) {
                continue;
            }

            $scene = unitScene();
            data_set($scene, $path, $output);
            $problems = [...$problems, ...sceneProblems($scene)];
        }

        if ($problems !== []) {
            $failures[$index] = ['input' => $case['input'], 'output' => $output, 'problems' => $problems];
        }
    }

    expect($failures)->toBe([]);
});

it('keeps every text the converter makes within the limit of a description', function () {
    $tooLong = [];

    foreach (converterTextCases() as $index => $case) {
        if (mb_strlen((string) $case['output']) > SceneValidator::ALT_MAX) {
            $tooLong[] = $index;
        }
    }

    expect($tooLong)->toBe([]);
});

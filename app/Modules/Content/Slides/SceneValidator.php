<?php

namespace App\Modules\Content\Slides;

use App\Support\Text\PlainText;

/**
 * The closed allow-list of an interactive scene (owner decision O-16,
 * docs/interactive-slides.md, format version 1; the TypeScript contract is
 * resources/js/components/slides/scene/types.ts and its SCENE_LIMITS). A
 * scene is a PowerPoint deck converted in the author's browser into an
 * inert description: per slide a base picture, transparent layer pictures,
 * tappable hotspots with jumps and show/hide steps, and looping animations.
 * The server only stores and validates it; the student player only follows
 * it. Nothing in it is ever executed.
 *
 * validate() refuses, with a machine code per problem and the path of the
 * field inside the scene:
 *
 * - any key the format does not name, anywhere, and any key it requires but
 *   lacks; wrong types; non-finite numbers; numbers outside their range;
 * - keys that do not match `^[a-z][a-z0-9]{0,15}$` or repeat (slides, and
 *   within a slide its layers and its hotspots);
 * - a start slide, a jump target, a step layer, an animation layer or a
 *   hotspot's own layer that does not exist (layers are looked up on the
 *   same slide only);
 * - a hotspot with neither a jump nor a step, a box smaller than 4 or lying
 *   more than 64 outside the slide;
 * - a fade or a rotate whose keyframes are fewer than 2 or more than 8,
 *   whose offsets do not strictly ascend from 0 to 1, or whose values leave
 *   0..1 (opacity) or -360..360 (degrees); a repeat that is not a whole
 *   number from 1 to 1000 or "indefinite"; an effect that runs more than one
 *   cycle with a cycle (dur) under 400 ms (nothing flickers or shakes on a
 *   child's screen faster than that);
 * - a layer that would flash or shake more than three times a second however
 *   its effects, delays, repeats and steps are combined, and a step list that
 *   shows and hides one layer more than six times in a second (SceneMotion;
 *   codes flash_rate, shake_rate, steps_dense);
 * - more than 40 slides, 12 layers, 24 hotspots, 24 animations or 32
 *   onEnter steps per slide, 16 steps per hotspot or 150 distinct pictures,
 *   or a scene over 200 KiB of UTF-8 JSON, measured as it is stored;
 * - an alt text on a slide or a name on a hotspot without at least one
 *   visible character (not only whitespace, zero-width or other invisible
 *   characters);
 * - texts that hold a web address (`scheme://`, `www.`, `mailto:`,
 *   `javascript:`, `data:` and the like) or an ASCII angle bracket (labels
 *   and alts are plain words; the converter writes the full-width `＜` `＞`
 *   for a maths slide's less-than and greater-than signs), and picture
 *   references that are not media ids (so no URL fits anywhere).
 *
 * It returns the normalised scene (texts cleaned with PlainText, integral
 * floats as integers, keys in the contract's order), which is what is
 * stored, hashed and delivered. Whether a picture exists, is stored and is
 * an image is the save's job (it needs the database); this class is pure:
 * no framework, no configuration, no clock.
 */
final class SceneValidator
{
    public const VERSION = 1;

    public const SLIDES_MAX = 40;

    public const LAYERS_MAX = 12;

    public const HOTSPOTS_MAX = 24;

    public const STEPS_MAX = 16;

    public const ANIMATIONS_MAX = 24;

    public const KEYFRAMES_MAX = 8;

    public const KEYFRAMES_MIN = 2;

    /** Steps that run when a slide appears. */
    public const ON_ENTER_MAX = 32;

    /** The shortest cycle (dur) of an effect that runs more than once: nothing flickers or shakes faster. */
    public const MIN_CYCLE_MS = 400;

    /**
     * Motion safety (SceneMotion, D-244 and D-248): in any window of this many milliseconds one layer has at most
     * FLASH_MAX_TRANSITIONS fade swings, SHAKE_MAX_SWINGS rotate or scale swings and, in one step list, STEP_MAX_TOGGLES
     * show/hide toggles. Six in a second are three flashes a second, the standard of LottieValidator.
     */
    public const FLASH_WINDOW_MS = 1000;

    public const FLASH_MAX_TRANSITIONS = 6;

    /** A fade swing counts from this change of opacity (20 of 100 points, as in the Lottie standard). */
    public const FLASH_MIN_SWING = 0.2;

    public const SHAKE_MAX_SWINGS = 6;

    /** A rotate swing counts from this many degrees from one extreme to the next. */
    public const SHAKE_MIN_SWING_DEG = 10;

    /** A size-change swing counts from this fraction of the layer's size. */
    public const SHAKE_MIN_SWING_SCALE = 0.25;

    public const STEP_MAX_TOGGLES = 6;

    /** Only the first cycles of an effect are looked at (16 cycles of at least 400 ms are over 6 seconds). */
    public const MOTION_MAX_CYCLES = 16;

    public const MEDIA_MAX = 150;

    /** The serialised scene as it is stored (after cleaning and normalisation), UTF-8 bytes (200 KiB). */
    public const JSON_BYTES_MAX = 204800;

    /**
     * What is read at all: three times the stored limit, because cleaning
     * (NFC splits some Bengali letters in two) can grow a text. The limit
     * proper is measured on the stored form.
     */
    public const RAW_BYTES_MAX = 614400;

    /** Entries (list items and object members) of a scene; the request check bounds a scene by this before anything reads it. */
    public const NODES_MAX = 50000;

    /** Nesting levels of a scene, the scene object being level 1; a valid scene needs 8. */
    public const DEPTH_MAX = 12;

    public const KEY_PATTERN = '/^[a-z][a-z0-9]{0,15}$/D';

    public const LABEL_MAX = 200;

    public const ALT_MAX = 600;

    /** Every time and duration, in milliseconds. */
    public const MS_MAX = 60000;

    public const REPEAT_MAX = 1000;

    public const SIZE_W_MIN = 320;

    public const SIZE_W_MAX = 3840;

    public const SIZE_H_MIN = 180;

    public const SIZE_H_MAX = 2160;

    /** A box may lie partly outside the slide by at most this many scene pixels on any side. */
    public const OVERHANG = 64;

    public const BOX_MIN = 4;

    public const BY_MIN = 0.1;

    public const BY_MAX = 4;

    public const DEG_MAX = 360;

    /** A scene row's alt text is the start slide's, cut at this many characters (the slide row's own limit). */
    public const ROW_ALT_MAX = 250;

    /**
     * Every code validate() can report; each names the message
     * `content.validation.scene_<code>` in both languages.
     *
     * @var list<string>
     */
    public const CODES = [
        'shape', 'unknown_key', 'required', 'version', 'size_range', 'number_type', 'number_range', 'text_type', 'text_length',
        'text_markup', 'alt_empty', 'label_empty', 'bool_type', 'enum', 'key_pattern', 'key_duplicate', 'media_ref',
        'start_unknown', 'jump_unknown', 'jump_shape', 'layer_unknown', 'hotspot_inert', 'box_small', 'box_outside',
        'offsets_order', 'offsets_edge', 'by_shape', 'keyframe_shape', 'repeat', 'cycle_short', 'slides_empty', 'keyframes_few',
        'limit_slides', 'limit_layers', 'limit_hotspots', 'limit_steps', 'limit_animations', 'limit_keyframes',
        'limit_media', 'limit_bytes', 'flash_rate', 'shake_rate', 'steps_dense',
    ];

    /** The relative jumps (types.ts SceneJump). */
    public const JUMP_RELS = ['next', 'previous', 'first', 'last', 'back'];

    /** What a step does to a layer (types.ts SceneStep). */
    public const STEP_OPS = ['show', 'hide'];

    /** The effects an animation may have (types.ts SceneEffect). */
    public const EFFECT_KINDS = ['scale', 'fade', 'rotate'];

    /**
     * Text that is not plain words: an ASCII angle bracket (HTML, and the
     * less-than and greater-than signs, which the converter writes
     * full-width), `scheme://` of any scheme, `www.`, and the schemes that
     * need no slashes. Of those, `javascript:`, `vbscript:`, `livescript:`
     * and `mailto:` are refused with anything after the colon; `data:`,
     * `tel:`, `file:` and the like only when text follows the colon
     * directly (a slide that reads "Data: 3, 5, 7" is plain words). Tested on
     * the text without its invisible format characters.
     */
    private const MARKUP = '/[<>]|[a-z][a-z0-9+.\-]*:\/\/|(?<![a-z0-9])www\.|(?<![a-z0-9+.\-])(?:javascript|vbscript|livescript|mailto)\s*:|(?<![a-z0-9+.\-])(?:data|tel|sms|blob|file|about|intent|callto|view-source|ms-[a-z0-9\-]+):\S/iu';

    /** Format characters and the letters that draw nothing (the Hangul fillers) hide nothing from a reader but are no visible character. */
    private const INVISIBLE = '/[\p{Cf}\x{115F}\x{1160}\x{3164}\x{FFA0}]/u';

    /** A visible character: a letter, number, punctuation mark or symbol that draws something. */
    private const VISIBLE = '/(?![\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}\x{1D159}\x{FFFC}])[\p{L}\p{N}\p{P}\p{S}]/u';

    private const ERRORS_MAX = 20;

    /** @var list<array{path: string, code: string, replace: array<string, int|float|string>}> */
    private array $errors = [];

    private function __construct() {}

    public static function validate(mixed $scene): SceneResult
    {
        $validator = new self;
        $clean = $validator->scene($scene);

        return new SceneResult($validator->errors === [] ? $clean : null, $validator->errors);
    }

    /**
     * The start slide's base picture, which is the picture of the scene's
     * slide row (the poster). Null when the scene has no such slide.
     *
     * @param  array<string, mixed>  $scene  a validated scene
     */
    public static function posterOf(array $scene): ?string
    {
        $poster = self::startSlide($scene)['base'] ?? null;

        return is_string($poster) ? $poster : null;
    }

    /**
     * The alt text of the scene's slide row: the start slide's alt cut at
     * 250 characters (code points), trimmed. Null when the scene has no
     * start slide.
     *
     * @param  array<string, mixed>  $scene  a validated scene
     */
    public static function altOf(array $scene): ?string
    {
        $alt = self::startSlide($scene)['alt'] ?? null;

        return is_string($alt) ? PlainText::clean(mb_substr($alt, 0, self::ROW_ALT_MAX)) : null;
    }

    /**
     * @param  array<string, mixed>  $scene
     * @return array<string, mixed>|null
     */
    private static function startSlide(array $scene): ?array
    {
        foreach (is_array($scene['slides'] ?? null) ? $scene['slides'] : [] as $slide) {
            if (is_array($slide) && ($slide['key'] ?? null) === ($scene['start'] ?? false)) {
                return $slide;
            }
        }

        return null;
    }

    // ——— The scene ———

    /**
     * @return array<string, mixed>|null
     */
    private function scene(mixed $scene): ?array
    {
        if (! self::isObject($scene)) {
            $this->fail('', 'shape');

            return null;
        }

        // A bounded encode first: it refuses absurd nesting, invalid text and non-finite numbers, and bounds the work.
        // The limit proper is measured below on the scene as it is stored (cleaning can make a text longer).
        $json = json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, self::DEPTH_MAX);

        if ($json === false) {
            $this->fail('', 'shape');

            return null;
        }

        if (strlen($json) > self::RAW_BYTES_MAX) {
            $this->fail('', 'limit_bytes', ['max' => self::JSON_BYTES_MAX]);

            return null;
        }

        $this->object($scene, '', ['v', 'size', 'start', 'slides']);

        if (array_key_exists('v', $scene) && (self::normal($scene['v']) !== self::VERSION)) {
            $this->fail('v', 'version');
        }

        $size = array_key_exists('size', $scene) ? $this->size($scene['size']) : null;
        $list = $this->items($scene, 'slides', '', self::SLIDES_MAX, 'limit_slides', 1, 'slides_empty');

        $known = [];

        foreach ($list ?? [] as $slide) {
            if (is_array($slide) && is_string($slide['key'] ?? null) && preg_match(self::KEY_PATTERN, $slide['key']) === 1) {
                $known[$slide['key']] = true;
            }
        }

        $seen = [];
        $pictures = [];
        $slides = [];

        foreach ($list ?? [] as $index => $slide) {
            $slides[] = $this->slide($slide, "slides.{$index}", $known, $seen, $pictures, $size);
        }

        $start = null;

        if (array_key_exists('start', $scene) && $list !== null) {
            $start = $this->reference($scene['start'], 'start', $known, 'start_unknown');
        }

        if (count($pictures) > self::MEDIA_MAX) {
            $this->fail('slides', 'limit_media', ['max' => self::MEDIA_MAX]);
        }

        $clean = ['v' => self::VERSION, 'size' => $size, 'start' => $start, 'slides' => $slides];

        // The size of the scene as it will be stored, so that a saved scene always validates again.
        if ($this->errors === [] && strlen((string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > self::JSON_BYTES_MAX) {
            $this->fail('', 'limit_bytes', ['max' => self::JSON_BYTES_MAX]);
        }

        return $clean;
    }

    /**
     * @return array{w: int|float, h: int|float}|null
     */
    private function size(mixed $size): ?array
    {
        if (! $this->object($size, 'size', ['w', 'h'])) {
            return null;
        }

        $w = $this->number($size, 'w', 'size', self::SIZE_W_MIN, self::SIZE_W_MAX, 'size_range');
        $h = $this->number($size, 'h', 'size', self::SIZE_H_MIN, self::SIZE_H_MAX, 'size_range');

        return $w === null || $h === null ? null : ['w' => $w, 'h' => $h];
    }

    /**
     * @param  array<string, true>  $known  the slide keys
     * @param  array<string, true>  $seen  slide keys met so far
     * @param  array<string, true>  $pictures
     * @param  array{w: int|float, h: int|float}|null  $size
     * @return array<string, mixed>|null
     */
    private function slide(mixed $slide, string $path, array $known, array &$seen, array &$pictures, ?array $size): ?array
    {
        if (! $this->object($slide, $path, ['key', 'alt', 'altAuto', 'base', 'layers', 'hotspots', 'animations', 'onEnter'])) {
            return null;
        }

        $key = $this->key($slide, 'key', $path, $seen);
        // A blank text reaches the server as null (the request middleware turns '' into null): both mean "no description".
        $alt = $this->text($slide, 'alt', $path, self::ALT_MAX);

        if (array_key_exists('alt', $slide) && ($slide['alt'] === null || ($alt !== null && ! self::visible($alt)))) {
            $this->fail(self::join($path, 'alt'), 'alt_empty');
        }

        $altAuto = $this->bool($slide, 'altAuto', $path);
        $base = $this->media($slide, 'base', $path);

        if ($base !== null) {
            $pictures[$base] = true;
        }

        $layerKeys = [];
        $layers = [];
        $layerList = $this->items($slide, 'layers', $path, self::LAYERS_MAX, 'limit_layers');

        foreach ($layerList ?? [] as $index => $layer) {
            $layers[] = $this->layer($layer, self::join($path, 'layers', (string) $index), $layerKeys, $pictures, $size);
        }

        // A layer list that was refused (too long, not a list) names no layers: what refers to layers is then not judged.
        $layerKeys = $layerList === null && array_key_exists('layers', $slide) ? null : $layerKeys;

        $hotspotKeys = [];
        $hotspots = [];

        foreach ($this->items($slide, 'hotspots', $path, self::HOTSPOTS_MAX, 'limit_hotspots') ?? [] as $index => $hotspot) {
            $hotspots[] = $this->hotspot($hotspot, self::join($path, 'hotspots', (string) $index), $hotspotKeys, $known, $layerKeys, $size);
        }

        $animations = [];

        foreach ($this->items($slide, 'animations', $path, self::ANIMATIONS_MAX, 'limit_animations') ?? [] as $index => $animation) {
            $animations[] = $this->animation($animation, self::join($path, 'animations', (string) $index), $layerKeys);
        }

        $onEnter = [];

        foreach ($this->items($slide, 'onEnter', $path, self::ON_ENTER_MAX, 'limit_steps') ?? [] as $index => $step) {
            $onEnter[] = $this->step($step, self::join($path, 'onEnter', (string) $index), $layerKeys);
        }

        $clean = [
            'key' => $key, 'alt' => $alt, 'altAuto' => $altAuto, 'base' => $base,
            'layers' => $layers, 'hotspots' => $hotspots, 'animations' => $animations, 'onEnter' => $onEnter,
        ];

        // Nothing flashes or shakes faster than a child's screen can bear, however effects, delays, repeats and steps combine.
        foreach (SceneMotion::problems($clean, $path) as $problem) {
            $this->fail($problem['path'], $problem['code'], $problem['replace']);
        }

        return $clean;
    }

    /**
     * @param  array<string, true>  $keys  layer keys met so far (the slide's layers)
     * @param  array<string, true>  $pictures
     * @param  array{w: int|float, h: int|float}|null  $size
     * @return array<string, mixed>|null
     */
    private function layer(mixed $layer, string $path, array &$keys, array &$pictures, ?array $size): ?array
    {
        if (! $this->object($layer, $path, ['key', 'media', 'x', 'y', 'w', 'h', 'label', 'hidden'])) {
            return null;
        }

        $key = $this->key($layer, 'key', $path, $keys);
        $media = $this->media($layer, 'media', $path);

        if ($media !== null) {
            $pictures[$media] = true;
        }

        $box = $this->box($layer, $path, $size);
        $label = $this->text($layer, 'label', $path, self::LABEL_MAX);

        // A layer's label is optional: a blank one, or one without a visible character, says nothing and is none.
        return [
            'key' => $key, 'media' => $media, ...$box, 'label' => $label === null || ! self::visible($label) ? null : $label, 'hidden' => $this->bool($layer, 'hidden', $path),
        ];
    }

    /**
     * @param  array<string, true>  $keys  hotspot keys met so far
     * @param  array<string, true>  $known  the slide keys
     * @param  array<string, true>|null  $layerKeys  the layers of this slide, null when its layer list was refused
     * @param  array{w: int|float, h: int|float}|null  $size
     * @return array<string, mixed>|null
     */
    private function hotspot(mixed $hotspot, string $path, array &$keys, array $known, ?array $layerKeys, ?array $size): ?array
    {
        if (! $this->object($hotspot, $path, ['key', 'x', 'y', 'w', 'h', 'label', 'jump', 'steps', 'layer'])) {
            return null;
        }

        $key = $this->key($hotspot, 'key', $path, $keys);
        $box = $this->box($hotspot, $path, $size);
        $label = $this->text($hotspot, 'label', $path, self::LABEL_MAX);

        if (array_key_exists('label', $hotspot) && ($hotspot['label'] === null || ($label !== null && ! self::visible($label)))) {
            $this->fail(self::join($path, 'label'), 'label_empty');
        }

        $jump = array_key_exists('jump', $hotspot) ? $this->jump($hotspot['jump'], self::join($path, 'jump'), $known) : null;
        $steps = [];

        foreach ($this->items($hotspot, 'steps', $path, self::STEPS_MAX, 'limit_steps') ?? [] as $index => $step) {
            $steps[] = $this->step($step, self::join($path, 'steps', (string) $index), $layerKeys);
        }

        if (array_key_exists('jump', $hotspot) && $hotspot['jump'] === null && ($hotspot['steps'] ?? null) === []) {
            $this->fail($path, 'hotspot_inert');
        }

        // The layer the button sits on (null: on the slide itself). While that layer is hidden the button is inert.
        $layer = array_key_exists('layer', $hotspot) && $hotspot['layer'] !== null
            ? $this->reference($hotspot['layer'], self::join($path, 'layer'), $layerKeys, 'layer_unknown')
            : null;

        return ['key' => $key, ...$box, 'label' => $label, 'jump' => $jump, 'steps' => $steps, 'layer' => $layer];
    }

    /**
     * `{to: key}`, `{rel: next|previous|first|last|back}` or `{end: true}`; null is no jump.
     *
     * @param  array<string, true>  $known
     * @return array<string, mixed>|null
     */
    private function jump(mixed $jump, string $path, array $known): ?array
    {
        if ($jump === null) {
            return null;
        }

        if (! self::isObject($jump) || count($jump) !== 1) {
            $this->fail($path, 'jump_shape');

            return null;
        }

        $name = array_key_first($jump);
        $value = $jump[$name];
        $at = self::join($path, (string) $name);

        if ($name === 'to') {
            $to = $this->reference($value, $at, $known, 'jump_unknown');

            return $to === null ? null : ['to' => $to];
        }

        if ($name === 'rel') {
            $rel = $this->choice($value, $at, self::JUMP_RELS);

            return $rel === null ? null : ['rel' => $rel];
        }

        if ($name === 'end') {
            if ($value !== true) {
                $this->fail($at, 'jump_shape');

                return null;
            }

            return ['end' => true];
        }

        $this->fail($at, 'unknown_key');

        return null;
    }

    /**
     * @param  array<string, true>|null  $layerKeys
     * @return array<string, mixed>|null
     */
    private function step(mixed $step, string $path, ?array $layerKeys): ?array
    {
        if (! $this->object($step, $path, ['at', 'op', 'layer'])) {
            return null;
        }

        $at = $this->number($step, 'at', $path, 0, self::MS_MAX);
        $op = array_key_exists('op', $step) ? $this->choice($step['op'], self::join($path, 'op'), self::STEP_OPS) : null;
        $layer = array_key_exists('layer', $step) ? $this->reference($step['layer'], self::join($path, 'layer'), $layerKeys, 'layer_unknown') : null;

        return ['at' => $at, 'op' => $op, 'layer' => $layer];
    }

    /**
     * @param  array<string, true>|null  $layerKeys
     * @return array<string, mixed>|null
     */
    private function animation(mixed $animation, string $path, ?array $layerKeys): ?array
    {
        if (! $this->object($animation, $path, ['layer', 'effect'])) {
            return null;
        }

        $layer = array_key_exists('layer', $animation) ? $this->reference($animation['layer'], self::join($path, 'layer'), $layerKeys, 'layer_unknown') : null;
        $effect = array_key_exists('effect', $animation) ? $this->effect($animation['effect'], self::join($path, 'effect')) : null;

        return ['layer' => $layer, 'effect' => $effect];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function effect(mixed $effect, string $path): ?array
    {
        if (! self::isObject($effect)) {
            $this->fail($path, 'shape');

            return null;
        }

        $kind = $effect['kind'] ?? null;
        $keys = match ($kind) {
            'scale' => ['kind', 'by', 'dur', 'autoRev', 'repeat', 'delay'],
            'fade', 'rotate' => ['kind', 'keyframes', 'dur', 'repeat', 'delay'],
            default => null,
        };

        if ($keys === null) {
            $this->fail(self::join($path, 'kind'), array_key_exists('kind', $effect) ? 'enum' : 'required');

            return null;
        }

        $this->object($effect, $path, $keys);

        $dur = $this->number($effect, 'dur', $path, 1, self::MS_MAX);
        $delay = $this->number($effect, 'delay', $path, 0, self::MS_MAX);
        $repeat = $this->repeat($effect, $path);

        // An effect that runs more than one cycle has a cycle of at least 400 ms: nothing flickers or shakes faster.
        if ($dur !== null && $repeat !== null && ($repeat === 'indefinite' || $repeat > 1) && $dur < self::MIN_CYCLE_MS) {
            $this->fail(self::join($path, 'dur'), 'cycle_short', ['min' => self::MIN_CYCLE_MS]);
        }

        if ($kind === 'scale') {
            return [
                'kind' => 'scale', 'by' => $this->by($effect, $path), 'dur' => $dur,
                'autoRev' => $this->bool($effect, 'autoRev', $path), 'repeat' => $repeat, 'delay' => $delay,
            ];
        }

        // Opacity 0..1 for a fade, degrees for a rotate.
        $keyframes = $this->keyframes($effect, $path, $kind === 'fade' ? 0 : -self::DEG_MAX, $kind === 'fade' ? 1 : self::DEG_MAX);

        return ['kind' => $kind, 'keyframes' => $keyframes, 'dur' => $dur, 'repeat' => $repeat, 'delay' => $delay];
    }

    /**
     * `repeat`: a whole number from 1 to 1000, or "indefinite".
     *
     * @param  array<string, mixed>  $effect
     */
    private function repeat(array $effect, string $path): int|string|null
    {
        if (! array_key_exists('repeat', $effect)) {
            return null;
        }

        $value = $effect['repeat'];

        if ($value === 'indefinite') {
            return 'indefinite';
        }

        // A whole number: 3 and 3.0 are the same JSON number to a browser; 2.5 is not a number of cycles.
        if ((is_int($value) || is_float($value)) && is_finite($value) && floor($value) === (float) $value && $value >= 1 && $value <= self::REPEAT_MAX) {
            return (int) $value;
        }

        $this->fail(self::join($path, 'repeat'), 'repeat', ['max' => self::REPEAT_MAX]);

        return null;
    }

    /**
     * @param  array<string, mixed>  $effect
     * @return list<int|float|null>|null
     */
    private function by(array $effect, string $path): ?array
    {
        if (! array_key_exists('by', $effect)) {
            return null;
        }

        $at = self::join($path, 'by');
        $by = $effect['by'];

        if (! is_array($by) || ! array_is_list($by) || count($by) !== 2) {
            $this->fail($at, 'by_shape');

            return null;
        }

        return [
            $this->element($by[0], self::join($at, '0'), self::BY_MIN, self::BY_MAX),
            $this->element($by[1], self::join($at, '1'), self::BY_MIN, self::BY_MAX),
        ];
    }

    /**
     * The keyframes of a fade or a rotate: 2 to 8 `[offset, value]` pairs, the
     * offsets 0…1 and strictly ascending, the first 0 and the last 1, the value
     * in [`$valueMin`, `$valueMax`] (opacity for a fade, degrees for a rotate).
     * Every cycle starts again at the first pair.
     *
     * @param  array<string, mixed>  $effect
     * @return list<list<int|float|null>|null>|null
     */
    private function keyframes(array $effect, string $path, int|float $valueMin, int|float $valueMax): ?array
    {
        $list = $this->items($effect, 'keyframes', $path, self::KEYFRAMES_MAX, 'limit_keyframes', self::KEYFRAMES_MIN, 'keyframes_few');

        if ($list === null) {
            return null;
        }

        $keyframes = [];
        $offsets = [];
        $previous = null;

        foreach ($list as $index => $pair) {
            $at = self::join($path, 'keyframes', (string) $index);

            if (! is_array($pair) || ! array_is_list($pair) || count($pair) !== 2) {
                $this->fail($at, 'keyframe_shape');
                $keyframes[] = null;
                $offsets[$index] = null;

                continue;
            }

            $offset = $this->element($pair[0], self::join($at, '0'), 0, 1);
            $value = $this->element($pair[1], self::join($at, '1'), $valueMin, $valueMax);

            if ($offset !== null && $previous !== null && $offset <= $previous) {
                $this->fail(self::join($at, '0'), 'offsets_order');
            }

            $previous = $offset ?? $previous;
            $offsets[$index] = $offset;
            $keyframes[] = [$offset, $value];
        }

        // A cycle covers 0..1: the first pair at the start, the last at the end.
        $last = count($list) - 1;

        if (($offsets[0] ?? 0) !== 0) {
            $this->fail(self::join($path, 'keyframes', '0', '0'), 'offsets_edge');
        }

        if (($offsets[$last] ?? 1) !== 1) {
            $this->fail(self::join($path, 'keyframes', (string) $last, '0'), 'offsets_edge');
        }

        return $keyframes;
    }

    /**
     * The x, y, w and h of a box in scene pixels: finite numbers, at least 4 wide and high, and no more than 64 outside the slide.
     *
     * @param  array<string, mixed>  $node
     * @param  array{w: int|float, h: int|float}|null  $size
     * @return array{x: int|float|null, y: int|float|null, w: int|float|null, h: int|float|null}
     */
    private function box(array $node, string $path, ?array $size): array
    {
        $box = [];

        foreach (['x', 'y', 'w', 'h'] as $name) {
            $box[$name] = array_key_exists($name, $node) ? $this->element($node[$name], self::join($path, $name), null, null) : null;
        }

        foreach (['w', 'h'] as $name) {
            if ($box[$name] !== null && $box[$name] < self::BOX_MIN) {
                $this->fail(self::join($path, $name), 'box_small', ['min' => self::BOX_MIN]);
                $box[$name] = null;
            }
        }

        if ($size !== null && ! in_array(null, $box, true)
            && ($box['x'] < -self::OVERHANG || $box['y'] < -self::OVERHANG
                || $box['x'] + $box['w'] > $size['w'] + self::OVERHANG || $box['y'] + $box['h'] > $size['h'] + self::OVERHANG)) {
            $this->fail($path, 'box_outside', ['max' => self::OVERHANG]);
        }

        return $box;
    }

    // ——— Field helpers: each returns the normalised value, or null after reporting a problem (or when the key is absent) ———

    /**
     * An object with exactly the allowed keys: unknown keys and missing keys are reported.
     *
     * @param  list<string>  $allowed
     */
    private function object(mixed $value, string $path, array $allowed): bool
    {
        if (! self::isObject($value)) {
            $this->fail($path, 'shape');

            return false;
        }

        foreach (array_keys($value) as $key) {
            if (! in_array($key, $allowed, true)) {
                $this->fail(self::join($path, (string) $key), 'unknown_key');
            }
        }

        foreach ($allowed as $key) {
            if (! array_key_exists($key, $value)) {
                $this->fail(self::join($path, $key), 'required');
            }
        }

        return true;
    }

    /**
     * A list of at most `$max` (and at least `$min`) entries; null when absent or refused.
     *
     * @param  array<string, mixed>  $node
     * @return list<mixed>|null
     */
    private function items(array $node, string $key, string $path, int $max, string $limitCode, int $min = 0, string $emptyCode = 'required'): ?array
    {
        if (! array_key_exists($key, $node)) {
            return null;
        }

        $value = $node[$key];
        $at = self::join($path, $key);

        if (! is_array($value) || ! array_is_list($value)) {
            $this->fail($at, 'shape');

            return null;
        }

        if (count($value) > $max) {
            $this->fail($at, $limitCode, ['max' => $max]);

            return null;
        }

        if (count($value) < $min) {
            $this->fail($at, $emptyCode, ['min' => $min]);

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, true>  $seen
     */
    private function key(array $node, string $name, string $path, array &$seen): ?string
    {
        if (! array_key_exists($name, $node)) {
            return null;
        }

        $value = $node[$name];
        $at = self::join($path, $name);

        if (! is_string($value) || preg_match(self::KEY_PATTERN, $value) !== 1) {
            $this->fail($at, 'key_pattern');

            return null;
        }

        if (isset($seen[$value])) {
            $this->fail($at, 'key_duplicate');

            return null;
        }

        $seen[$value] = true;

        return $value;
    }

    /**
     * A picture reference: a media id (ULID), lower-cased. Anything else, a URL included, is refused.
     *
     * @param  array<string, mixed>  $node
     */
    private function media(array $node, string $name, string $path): ?string
    {
        if (! array_key_exists($name, $node)) {
            return null;
        }

        $value = $node[$name];

        if (! is_string($value) || preg_match('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/Di', $value) !== 1) {
            $this->fail(self::join($path, $name), 'media_ref');

            return null;
        }

        return strtolower($value);
    }

    /**
     * A key that must be one of `$known` (any string, when the set of keys is unknown).
     *
     * @param  array<string, true>|null  $known
     */
    private function reference(mixed $value, string $at, ?array $known, string $code): ?string
    {
        if (! is_string($value) || ($known !== null && ! isset($known[$value]))) {
            $this->fail($at, $code);

            return null;
        }

        return $value;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function choice(mixed $value, string $at, array $allowed): ?string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            $this->fail($at, 'enum');

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function bool(array $node, string $name, string $path): ?bool
    {
        if (! array_key_exists($name, $node)) {
            return null;
        }

        if (! is_bool($node[$name])) {
            $this->fail(self::join($path, $name), 'bool_type');

            return null;
        }

        return $node[$name];
    }

    /**
     * A plain text, cleaned (PlainText) and counted after cleaning. A blank text is '' and an explicit null is null
     * (the request middleware turns '' into null): the caller decides whether either is allowed.
     *
     * @param  array<string, mixed>  $node
     */
    private function text(array $node, string $name, string $path, int $max): ?string
    {
        if (! array_key_exists($name, $node)) {
            return null;
        }

        $value = $node[$name];
        $at = self::join($path, $name);

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $this->fail($at, 'text_type');

            return null;
        }

        $clean = PlainText::clean($value);

        if (mb_strlen($clean) > $max) {
            $this->fail($at, 'text_length', ['max' => $max]);

            return null;
        }

        if (self::markup($clean)) {
            $this->fail($at, 'text_markup');

            return null;
        }

        return $clean;
    }

    /**
     * A number of a node in a range.
     *
     * @param  array<string, mixed>  $node
     */
    private function number(array $node, string $name, string $path, int|float $min, int|float $max, string $code = 'number_range'): int|float|null
    {
        if (! array_key_exists($name, $node)) {
            return null;
        }

        return $this->element($node[$name], self::join($path, $name), $min, $max, $code);
    }

    /**
     * A finite number, optionally inside [min, max]; integral floats become integers.
     */
    private function element(mixed $value, string $at, int|float|null $min, int|float|null $max, string $code = 'number_range'): int|float|null
    {
        if ((! is_int($value) && ! is_float($value)) || (is_float($value) && ! is_finite($value))) {
            $this->fail($at, 'number_type');

            return null;
        }

        if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
            $this->fail($at, $code, ['min' => $min ?? 0, 'max' => $max ?? 0]);

            return null;
        }

        return self::normal($value);
    }

    /**
     * A whole float becomes an integer; any other float is kept to 15 significant digits. The stored JSON column
     * reads a number of more than 15 digits back one step off (MySQL's JSON parser is exact only up to 15
     * digits), so a longer number would change on every save. Fifteen digits are 1e-15 of the value: far below
     * a pixel, and what is stored, hashed and delivered is then exactly what was validated.
     */
    private static function normal(mixed $value): mixed
    {
        if (! is_float($value) || ! is_finite($value)) {
            return $value;
        }

        if (floor($value) !== $value) {
            $value = (float) sprintf('%.14e', $value);
        }

        return floor($value) === $value && abs($value) < 1e15 ? (int) $value : $value;
    }

    /**
     * Whether a text is not plain words: it holds an ASCII angle bracket or a web address (see MARKUP). Labels and alts are plain words.
     */
    private static function markup(string $text): bool
    {
        // Tested without the invisible format characters that could hide a scheme ("java<ZWSP>script:").
        return $text !== '' && preg_match(self::MARKUP, (string) preg_replace(self::INVISIBLE, '', $text)) === 1;
    }

    /**
     * Whether a text holds at least one visible character: not only whitespace, zero-width or other format
     * characters, variation selectors, fillers or combining marks.
     */
    private static function visible(string $text): bool
    {
        return preg_match(self::VISIBLE, $text) === 1;
    }

    private static function isObject(mixed $value): bool
    {
        return is_array($value) && $value !== [] && ! array_is_list($value);
    }

    private static function join(string ...$parts): string
    {
        return implode('.', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<string, int|float|string>  $replace
     */
    private function fail(string $path, string $code, array $replace = []): void
    {
        if (count($this->errors) < self::ERRORS_MAX) {
            $this->errors[] = ['path' => $path, 'code' => $code, 'replace' => $replace];
        }
    }
}

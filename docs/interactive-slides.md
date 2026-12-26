# Interactive slides (scene decks)

Owner decision **O-16**, 2026-11-03. This replaces O-10 ("a `.pptx` becomes one picture per slide") for PowerPoint
uploads, and amends D-187 (typed alt text) and D-190 (player timing). Everything else about slides and lessons stands.

Recorded in `decisions.md` as O-16 and D-236…D-250 (D-248: the flicker and shake rule; D-249: the loading placeholder and the lost picture; D-250: the end card hold).

## What the owner asked for

1. A one-button PowerPoint upload: no converting slides to pictures, no per-slide captions or descriptions, no extra
   options or steps.
2. A student player that feels like PowerPoint's presentation mode for **interactive, game-like decks**: Start and Next
   buttons, click-an-answer feedback, animations, slide-to-slide navigation. Later: recorded narration, transitions,
   video, Morph (not in the first release; see "Reserved").

Owner answers in chat (2026-11-03): a converter that makes an inert format in the author's browser (not running the
`.pptx` on children's phones); slide-game feedback is **ungraded fun practice** (nothing recorded, no stars; mastery
still comes from the server-graded check questions, D-147/D-154 unchanged); the owner's other decks also use narration,
transitions and video/Morph.

Sample deck studied: `রোবটের সংখ্যা মিশন.pptx` (12 slides): slide-jump links on shapes **and on text runs**, click on a
shape that shows then hides another shape (`interactiveSeq`, `p:set style.visibility`, delay 1.5 s), looping emphasis
effects (Pulse = `animEffect fade` + `animScale` 105 % autoRev; Teeter = `animRot` steps). No audio, video,
transitions, macros.

## The idea in one paragraph

The author's browser opens the `.pptx` (the existing `@aiden0z/pptx-renderer`, already in the Studio chunk), reads the
slide XML for links and the timing tree, and builds a **scene**: per slide one _base_ picture (everything that is always
visible), one transparent _layer_ picture for each shape the animations touch, the _hotspots_ (tappable boxes) with
what they do, and the _animations_. The pictures go through the existing private image pipeline; the scene is plain
JSON stored with the slide and validated against a closed allow-list. The server never opens the `.pptx`. The student
player draws pictures and follows the list. Children's phones never run anything from the file.

## Format (version 1)

TypeScript is the source: `resources/js/components/slides/scene/types.ts`. The PHP `SceneValidator` enforces the same
rules. Coordinates are scene pixels (the slide's size, normally 1280 × 720, origin top left).

```jsonc
{
    "v": 1,
    "size": { "w": 1280, "h": 720 },
    "start": "s1",
    "slides": [
        {
            "key": "s3", // ^[a-z][a-z0-9]{0,15}$, unique among slides
            "alt": "Level-1 একটি গুঁড়া দুধের দাম …",
            "altAuto": true,
            "base": "<media id>", // picture of everything always visible
            "layers": [
                {
                    "key": "l15",
                    "media": "<media id>",
                    "x": 4,
                    "y": 640,
                    "w": 440,
                    "h": 52,
                    "label": "আবার চেস্টা করো",
                    "hidden": true,
                },
            ],
            "hotspots": [
                {
                    "key": "h18",
                    "x": 220,
                    "y": 600,
                    "w": 110,
                    "h": 64,
                    "label": "৭৭৮",
                    "jump": { "to": "s4" },
                    "steps": [],
                    "layer": null,
                },
                {
                    "key": "h20",
                    "x": 560,
                    "y": 590,
                    "w": 140,
                    "h": 64,
                    "label": "৭৬৮",
                    "jump": null,
                    "layer": null,
                    "steps": [
                        { "at": 0, "op": "show", "layer": "l15" },
                        { "at": 1500, "op": "hide", "layer": "l15" },
                    ],
                },
            ],
            "animations": [
                {
                    "layer": "l9",
                    "effect": {
                        "kind": "scale",
                        "by": [1.05, 1.05],
                        "dur": 500,
                        "autoRev": true,
                        "repeat": "indefinite",
                        "delay": 0,
                    },
                },
                {
                    "layer": "l11",
                    "effect": {
                        "kind": "rotate",
                        "keyframes": [
                            [0, 0],
                            [0.25, -5],
                            [0.75, 5],
                            [1, 0],
                        ],
                        "dur": 600,
                        "repeat": 3,
                        "delay": 0,
                    },
                },
            ],
            "onEnter": [],
        },
    ],
}
```

- `jump`: `{to: slideKey}`, `{rel: 'next'|'previous'|'first'|'last'|'back'}` or `{end: true}` (leave the scene).
- `steps` run on a click, `at` ms after it; a click on a hotspot whose steps are still running is ignored (PowerPoint's
  "restart when not active"). `onEnter` steps run when the slide appears.
- `hotspot.layer`: the layer the button sits on, or `null`. While that layer is hidden the button is **inert** (not
  tappable, not focusable, not announced): a "Next" arrow that PowerPoint shows only after the right answer cannot be
  tapped before it appears.
- `effect.kind`: `scale`, `fade` (keyframes `[offset, opacity]`), `rotate` (keyframes `[offset, degrees]`, the angle
  relative to the resting position; every cycle starts again at the first pair, so a looping cycle ends where it began:
  Teeter is 0 → −a → +a → 0). They start `delay` ms after the slide appears. `repeat` is a whole number or
  `"indefinite"`; an effect that runs more than one cycle has a cycle of at least 400 ms, and however the effects,
  delays, repeats and steps of one picture are combined it never flashes or shakes more than 3 times a second (see
  "Flicker and shake" below). A `scale` without `autoRev` and with a finite `repeat` keeps its final size (PowerPoint's
  Grow/Shrink). Anything else in a deck is reported to the author and left out; it is never guessed.

### Limits (converter, server and player agree)

| What                                                   | Limit                                                                                                                                                                                                                                                                                                                                                                                           |
| ------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Slides per scene                                       | 40                                                                                                                                                                                                                                                                                                                                                                                              |
| Layers / hotspots / animations per slide               | 12 / 24 / 24                                                                                                                                                                                                                                                                                                                                                                                    |
| Steps per hotspot / `onEnter` steps                    | 16 / 32                                                                                                                                                                                                                                                                                                                                                                                         |
| Keyframes of a fade or a rotate                        | 2…8, offsets strictly ascending, first 0, last 1                                                                                                                                                                                                                                                                                                                                                |
| Distinct pictures per scene                            | 150                                                                                                                                                                                                                                                                                                                                                                                             |
| Scene JSON                                             | 200 KiB (UTF-8)                                                                                                                                                                                                                                                                                                                                                                                 |
| Keys                                                   | `^[a-z][a-z0-9]{0,15}$`; slides, layers and hotspots are unique within their kind and slide                                                                                                                                                                                                                                                                                                     |
| `label` / `alt`                                        | 200 / 600 characters; non-empty `alt` on every slide and non-empty `label` on every hotspot (a button needs a name; the converter falls back to "বোতাম")                                                                                                                                                                                                                                        |
| Times (`at`, `dur`, `delay`)                           | 0…60 000 ms; `dur` ≥ 1; repeat a whole number 1…1000 or `"indefinite"`; when an effect runs more than one cycle (repeat above 1 or indefinite) `dur` ≥ 400 ms (the floor is on `dur` itself; a scale with `autoRev` really takes 2 × `dur`, so the converter raises a faster one to 400 ms and keeps its fade in step with whole cycles)                                                        |
| Flicker and shake, per layer, in any window of 1000 ms | at most 6 fade swings (each ≥ 0.2 of the opacity), 6 rotate or scale swings (each ≥ 10° or ≥ 0.25 of the size) and 6 show/hide toggles per step list; only the first 16 cycles of an effect are looked at. The exact algorithm is in "Flicker and shake" below                                                                                                                                  |
| Slide size                                             | 320…3840 × 180…2160                                                                                                                                                                                                                                                                                                                                                                             |
| Boxes                                                  | `w`, `h` ≥ 4; may overhang the slide by at most 64 px                                                                                                                                                                                                                                                                                                                                           |
| Numbers                                                | finite; `by` 0.1…4; rotate degrees −360…360; opacity 0…1. A whole float is stored as an integer and any other number keeps 15 significant digits (the JSON column reads back 17-digit floats one step off, so a re-save would drift)                                                                                                                                                            |
| Text (`label`, `alt`)                                  | plain words: after cleaning (control and bidi characters removed) at least one visible character; no web address (`http(s)://`, `www.`, `mailto:`, `javascript:`, `data:` …) and no angle brackets (`<` `>`). The converter removes web addresses from the text it copies and writes the full-width `＜` `＞` for the two brackets, so an honest deck (a maths slide with `৩ < ৫`) always saves |

Unknown keys anywhere are refused (`content.validation.scene_*` codes; reuse the existing validation-error shape).
Every picture reference must be a media asset of kind `image` the author may use. No URLs, no HTML, no scripts.
The 200 KiB limit is measured on the scene as stored (after text cleaning and Unicode normalisation), so a scene that
was saved always validates again.

## Flicker and shake (motion safety, D-244 and D-248)

**The rule.** On a child's screen, one picture (layer) does not flash more than **3 times a second** and does not shake
or pulse more than **3 times a second**, as far as its own effects, delays, repeats and steps tell: the rule judges the
timing a PowerPoint deck can honestly or accidentally produce, and the converter, the server and the player all apply
it. A cheap phone and a photosensitive child are the case it is written for. The 400 ms floor of a repeating cycle
stays (it is only a floor: keyframes inside one cycle, effects chained by `delay` and step lists can still be fast).

**What it is not.** It is a guard against accident, not a defence against an author who writes a scene by hand to hurt
(the combinations under "Not covered" below defeat it by design: authors are trusted staff, and every deck is played
in the review preview before it is published). A claim of the form "can never flash" is therefore not made anywhere.

The numbers are the project's Lottie standard (`LottieValidator`): a flash is two transitions, so at most **6
transitions in any sliding window of 1000 ms**; a transition is a monotone change of at least 20 of 100 opacity points
between two turning points; the window is half-open (events exactly 1000 ms apart are in different windows). Three
implementations follow the rule and must agree, case by case, with the shared vectors
`tests/Fixtures/scene/motion-cases.json` (read by Pest in `SceneValidatorTest` and by the Vitest specs of the player's
guard and of the converter):

- **PHP `SceneValidator`** is the authority: it refuses the scene with a code and the path of the field.
- **The player's guard** (`sceneGuard.ts`) applies the same check to what it receives and does not play what fails
  (below), so a scene written around the server still cannot strobe.
- **The converter** never emits what the server refuses. When PowerPoint's own timing breaks the rule it changes the
  timing as little as it can (slower cycles, same-instant toggles collapsed, toggles spaced, the excess dropped, last
  first) and tells the author in a note that it changed what PowerPoint does.

### The algorithm

All times are milliseconds after the slide appears, as numbers (double precision, evaluated left to right as written
below). Every threshold comparison uses a tolerance: values 1e-9, times 1e-6 ms.

**1. Swing events of a list of samples.** A sample is `(t, v)`; samples are in non-decreasing time. With a minimum
swing `m`:

1. Keep a sample only if its `v` differs by more than 1e-9 from the previous kept sample (a flat stretch counts once,
   at its first sample).
2. Turning points: the first kept sample, the last kept sample, and every other kept sample at which the direction of
   the change flips: `(v − v_before) × (v_after − v) < 0`.
3. For every two consecutive turning points whose values differ by at least `m − 1e-9`, there is one **event**, at the
   time of the later point. (A monotone stretch of change is one swing, however many keyframes it has; a jump is a
   swing of no duration.)

**2. Samples of one effect.** `d` = `delay`, `D` = `dur`, `R` = `repeat`. The cycles looked at: `N = 16` when `R` is
`"indefinite"`, else `min(R, 16)`. The effect "ends in view" when `R` is a number and `R ≤ 16`. A time inside cycle `k`
(0 … `N − 1`) is `d + k × D + offset × D`.

| Kind     | Samples, in order                                                                                                                                                                                                                                                                                                             | Minimum swing `m` |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `fade`   | `(d, 1)`; then for every cycle `k` every keyframe `(offset, opacity)` as `(d + k × D + offset × D, opacity)`; then, if the effect ends in view, `(d + N × D, 1)`. A layer's own opacity is 1 and a fade does not hold (`fill: none`), so it starts from 1 and falls back to 1: both jumps count.                              | 0.2               |
| `rotate` | `(d, 0)`; then every keyframe `(offset, degrees)` of every cycle as above. Nothing after the last cycle (a rotation stays where it ended). Every cycle starts again at the first keyframe, so a cycle whose last angle differs from its first ends with a jump back: that jump is a swing.                                    | 10 degrees        |
| `scale`  | `p = max(abs(by[0] − 1), abs(by[1] − 1))`, `C = 2 × D` with `autoRev`, else `D`. `(d, 0)`; then for every cycle `k`: `(d + k × C, 0)`, `(d + k × C + D, p)`, and with `autoRev` also `(d + k × C + 2 × D, 0)`. Nothing after (a grow without "and back" stays grown; each further cycle starts small again, which is a jump). | 0.25              |

**3. "Crowded".** A list of event times, sorted ascending, is crowded when for some `i` the seventh event after it falls
less than 1000 ms later: `t[i + 6] − t[i] < 1000 − 1e-6`. (Equivalent: some half-open window of 1000 ms holds 7
events. Exactly 6 are allowed; 7 spread over exactly 1000 ms are allowed; 7 within 999 ms are refused.)

**4. Steps.** For one step list (a slide's `onEnter`, or one hotspot's `steps`):

1. Order the steps by `at`; steps with the same `at` stay in the order of the list (the player runs them that way).
2. Per layer, of the steps with the same `at` keep only the last (the others are undone at the same instant).
3. A **toggle** is a kept step whose `op` differs from the previous kept step of the same layer in the list. The first
   kept step of a layer in a list is always a toggle: what state the layer is in when a tap list starts is not known.
   A step that repeats the state (`show` after `show`) is no toggle.
4. The toggle times of one layer in one list that are crowded: the list is refused, code `steps_dense`, path the
   list (`onEnter` or `hotspots.<i>.steps`), once per list.

Each list is judged alone: two different hotspots are two different taps. The `onEnter` list and the effects both count
from the moment the slide appears (the model assumes they start together; an animation that is paused or only started
later moves them apart, which the model does not follow), so its toggles also join the flash timeline of their layer
(next step).

**5. Per layer.** For every layer of a slide, in the order of `layers`; effects that failed the 400 ms floor
(`cycle_short`) or any other check are not analysed.

- **Flash timeline.** The events (minimum swing 0.2) of the layer's `fade` effects, effect after effect in the order of
  the slide's `animations`, then the toggle times of the layer in `onEnter` (step 4, but only when those alone were not
  already refused). The first source after which the events so far are crowded is refused with code `flash_rate`; the
  path is `animations.<i>.effect` for that animation, or `onEnter`.
- **Shake timeline.** The events of the layer's `rotate` (minimum swing 10 degrees) and `scale` (0.25) effects
  together, in the order of the slide's `animations`. The first animation after which they are crowded is refused with
  code `shake_rate`, path `animations.<i>.effect`.
- One error per timeline. A layer's size, position and `hidden` flag do not matter: a layer that starts hidden can be
  shown. Different layers are judged one by one (a slide of independent pulsing buttons is fine).

**Why this is safe enough, and what it does not do.** Every swing is one transition in the sense of the Lottie
standard, so at most 3 flashes (or shakes) a second of a layer's own effects get through. Not covered, on purpose (found
by the third review, 2026-11-05; none of them can be produced by ordinary PowerPoint timing, which the converter
repairs, and each needs a scene written by hand or an unusual deck):

- swings smaller than the minimum (the owner's Teeter is ±2°, 4° peak to peak, and the Pulse's grow is 5 %), and
  several such small rotations (or growths) on one layer, which the browser adds up;
- **overlapping fades on one layer.** The browser draws the later fade over the earlier one (`composite: replace`), so
  the hand-over between two fades of different levels is a jump that belongs to neither fade, and a fade that stays at
  one level counts as no event. The rule adds the fades' own events and does not model the drawn signal;
- the sum of different layers (twelve staggered full-size layers add up; two overlapping full-slide layers in antiphase
  double the rate);
- a child tapping fast (each tap runs its own list, and a tap on a running list is ignored), and a tap list beside the
  same layer's endless effect (the taps are judged alone, and a tap can come at any phase of the effect);
- events after the 16th cycle of an effect: an endless effect keeps running for as long as the slide is shown, but is
  looked at for 16 cycles only, so a second endless effect, or toggles, that line up with it after more than 6 seconds
  are not seen. The converter's repair therefore never moves an effect that ends in view (a single beat, or a repeating
  effect of 2 to 16 cycles after slowing) into that unseen time beside an endless partner: it is slowed or started later
  only within the partner's looked-at part, ending a whole window before it, else left out (it may keep fewer cycles).
  Still uncovered: an endless effect set after a fixed one whose events reach past its horizon, two endless effects, and
  `onEnter` toggles or tap lists beside an endless effect. The converter's search for a slower cycle also grows the cycle
  by a tenth at a time and then narrows down, so a narrow stretch of cycle lengths that would fit can be stepped over;
  the effect is then left out although a valid slower version exists (found by the fourth review, 2026-11-09; in the
  reviewer's generated test families about 2 to 3 of every 100 left-out effects);
- the order of taps relative to `onEnter`.

Reduced motion (the system setting) and the player's "Pause animations" button stop every effect for a child who needs
that (answer steps still show and hide, calmly, within 2.5 s).

### Codes and vectors

| Code          | Meaning                                                                               | Path                                                       |
| ------------- | ------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| `cycle_short` | a repeating effect with a cycle under 400 ms (unchanged)                              | `…effect.dur`                                              |
| `flash_rate`  | the fades (and `onEnter` toggles) of one layer flash more than 3 times a second       | `slides.<s>.animations.<i>.effect` or `slides.<s>.onEnter` |
| `shake_rate`  | the rotations and size changes of one layer shake or pulse more than 3 times a second | `slides.<s>.animations.<i>.effect`                         |
| `steps_dense` | one step list shows and hides one layer more than 6 times in a second                 | `slides.<s>.onEnter` or `slides.<s>.hotspots.<h>.steps`    |

Messages are `content.validation.scene_<code>` in `lang/bn/content.php` and `lang/en/content.php`. The constants are in
`SCENE_LIMITS` (`flashWindowMs` 1000, `flashMaxTransitions` 6, `flashMinSwing` 0.2, `shakeMaxSwings` 6,
`shakeMinSwingDeg` 10, `shakeMinSwingScale` 0.25, `stepMaxToggles` 6, `motionMaxCycles` 16, besides `minCycleMs` 400)
and `SceneValidator::FLASH_*`, `SHAKE_*`, `STEP_*`, `MOTION_MAX_CYCLES`; a Pest test compares the two.

`tests/Fixtures/scene/motion-cases.json` is a list of cases `{name, note, layer, animations, onEnter, hotspotSteps,
expect, path}`. Each case is one slide with two layers: `l1` (from `layer`: `{hidden, w, h}`, at the slide's top left)
and `l2` (always a visible 100 × 100 layer), the `animations` and `onEnter` lists as written (every entry names its
layer, `l1` or `l2`), and one hotspot per entry of `hotspotSteps` (each entry is that hotspot's step list). `expect` is
`"ok"` or the one code the slide must be refused with, and `path` the path **inside the slide** of that single error
(`""` when ok). The cases cover the owner's Pulse, Teeter and banner, the strobes the reviewers found, both sides of
every edge (6 and 7 swings, 999, 1000 and 1002 ms, 0.19 and 0.2, 9.8 and 10 degrees), steps given out of order and
the chained effects. The file is the single source of truth for the three implementations: a case is added there
first, and then each implementation is made to agree with it.

## Where it lives

- **Slide row.** New `SlideType::Scene = 'scene'`. A scene row has `hold_seconds = null`, `loop = false`,
  `still_frame = null`, and per language (`bn` required; `en` all-or-nothing like every slide, D-187):
  `visual_media_id` = the start slide's base picture (the poster), `alt` = the start slide's `alt` (≤ 250), no caption,
  no narration, and the scene in a new nullable JSON column `content_slide_translations.scene`.
  A variant holding a scene row holds **only** that row (the scene is the whole variant); it counts as one slide in the
  30/60 limits. The `blocks` / `slides` rule of D-185 is unchanged.
- **Save.** The whole-document PUT carries `translations.<lang>.scene` on a slide input of `type: 'scene'`; validation
  failures use the existing problem list (`SlideProblems`) and submit blocks on them.
- **Hash, review, publish.** The canonical scene JSON joins the content hash only when present (the pinned-SHA tests
  of D-153 stay green). The media closure of a version (pinned media ids, learner media authorisation, publish
  re-checks, withdrawal) includes every picture a scene references.
- **Delivery.** `DeliveredSlide` gains `{kind: 'scene', alt, scene: DeliveredScene}`; `scene.media` maps each media id
  to the usual `DeliveredMedia`. The preview and the library use the same shape (D-198), so a reviewer plays exactly
  what a child plays.
- **Media uploads.** Pictures use the existing image pipeline (PNG or JPEG in, WebP out, ≤ 5 MB). The converter
  uploads each distinct picture once; the hourly upload limit is raised so a 40-slide deck can be imported.

## Studio (the author's side)

- **One button.** The PowerPoint importer (`SceneDeckImporter.vue`) is the Studio's only `.pptx` path; the Bangla and
  English scenes are separate (the English scene is all-or-nothing like every English slide). It reaches the converter
  only through `import()` (and `import type`), so no student page can ever load it (`packageImports.spec.ts`).
- **Save waits for the import.** While a file is converting or uploading, `IMPORT_GATE` (`authoring/importGate.ts`)
  holds Save, the workflow bar and the leave guard, with a visible reason (`studio.waitForImport`,
  `studio.leaveImporting`); no importer starts while the page is saving. Reloading the page after a save conflict drops a running import with the same notice (nothing is added to the lesson). An import that had to stop is counted and the
  page says so (`authoring.scene.dropped`).
- **Refresher and practice sets** count every slide of a deck against their limit of 12 slides (a scene counts as one
  slide only against the 30 and 60 limits of other sets). The author's browser checks this after conversion and before any
  picture is uploaded, for the Bangla scene (`SceneKindLimit`); the server has the last word.
- **Refusals the author sees in words**, each with its own wording and, where trying again can help, a "Try again" button:
  `SceneToolsUnavailable` (the converter's chunks did not load), `SceneFileNotRead` (the browser could not read the
  file), and the converter's own kinds. A new scene file clears the errors recorded for the old one.
- **Server refusals** of a saved scene are worded in the Studio from the validator's code and path
  (`SCENE_INVALID_REASONS`, `describeScenePath`), including `flash_rate`, `shake_rate` and `steps_dense` with what to
  do in PowerPoint.

## Student player

- A scene slide is **interactive**: it never advances by a timer and there is no start card (no "play by itself").
  The controls offer **Continue** (leaves the scene, like `{end:true}`), **Pause animations**, full screen, and the usual
  "I didn't understand". Pause, reduced motion and a hidden page stop every animation.
- Hotspots are real `<button>`s named by `label`, in reading order, with a visible focus ring; a hotspot whose `layer`
  is hidden is inert; layers that appear announce their `label` in a polite live region. Tap targets are at least
  96 × 64 scene pixels (the converter widens small text boxes; very wide empty ones are narrowed to the text), and on a
  phone a tap within 44 × 44 CSS pixels around a button's centre reaches it (the button itself keeps its drawn size); where two buttons are close, the one drawn under the finger
  wins (a widened target never takes a tap from the visible box of a neighbour).
- **Which button a tap means** (`hitTest.ts`, `pickTarget`). A tap on the empty stage is decided in this order:
    1. A tap inside the drawn box of one or more real buttons goes to the smallest of them (a small button on a bigger
       one is the one meant).
    2. A tap beside a button goes to the nearest real button whose reach, its box widened to at least 44 × 44 CSS pixels
       around its centre, contains the tap (a tie goes to the nearer centre, then the smaller box). A small button is
       therefore easy to hit and never takes a tap from the visible box of a neighbour.
    3. Only when no real button is in reach does the tap go to the whole-slide "next slide" button (`hnext`, the
       converter's button for a slide with no way forward, D-243).
- **`hnext` is a background button.** It is first in the reading order (a screen reader reads it before the real buttons,
  which then follow in their own order, as if `hnext` were not there), gets no pointer events and no hover tint (so it
  never covers a real button), and stays in the page: it can be focused with the keyboard, keeps its focus ring and its
  name, and Enter or Space on it moves on. The stage shows the pointer cursor while it exists.
- **Settle time (D-247).** For 350 ms (`SCENE_SETTLE_MS`) after a slide changes by a jump, after the scene is
  restarted, or after the slide's base picture arrives (an uncached picture: the window starts again at its arrival;
  a picture the browser already holds starts none), a **pointer** tap on a button that jumps is ignored and its steps do not run, so that a double tap meant for
  the previous slide cannot skip the question the child has just arrived at. Buttons that only show or hide something
  answer at once (except for a finger while the picture is loading or lost, below); keyboard and assistive-technology activation (a click with no pointer: Enter, Space, a screen reader)
  is never held back; `jump()` itself is not held, and the first tap after the scene opened is held only while its picture was not already there; a clock that was set back
  never holds a tap. An ignored tap does not clear the "game ends here" note.
- **Loading placeholder (D-249).** A slow phone shows nothing for a moment while the first picture comes. If the base
  picture of the slide has not loaded after 200 ms, a calm text ("স্লাইড আসছে…" / "Loading the slide…", key
  `slides.scene.loading`) with a quiet bar appears over the slide (`role="status"`, `aria-busy="true"`, the language of
  the lesson, no layout shift, no taps taken, not announced by a screen reader); the bar is static under reduced
  motion, the text stays. It goes when the picture has loaded or has been lost, and a picture the browser already holds
  never shows it. **Input while the picture is not there:** a pointer tap (stage, tap areas and answer buttons) is ignored
  while the picture is loading or lost, because the child cannot see what they would tap; keyboard and assistive
  technology are not held while it is only loading. The stage carries `data-picture="loading|loaded|failed"`.
- **A lost or stalled picture (D-249).** A picture is lost when its request fails (`error`) or when 10 s
  (`SCENE_PICTURE_STALL_MS`) pass with neither `load` nor `error`. The stage then shows a calm sentence over the whole
  slide ("স্লাইডটা আসতে পারেনি।" / "The slide did not arrive.", key `slides.scene.failed`) with a "Try again" button
  (`slides.scene.retry`), announced once per loss in the polite live region. The request is **not** cancelled by the
  stall: if the picture still arrives, the sentence goes, the slide plays and the settle window starts as for any
  arriving picture; only pressing Try again makes a new request, and it asks under a new address
  (`?try=1`, `?try=2`, … on the slide's own address; the next slide starts from its plain address again). A browser joins a
  new image of the same address to a request that is still pending, and the pending one is usually the look-ahead image
  of the slide before, which lives on after it has left the page, so Try again did nothing for a picture that hangs
  (found in a real browser in round 4). The media route is authorised by the session, takes no signature and ignores the
  query. It is the same picture, so an expired or denied one still needs a page reload. While lost, the tap areas are `inert` (the one exception to "the keyboard is never held"), so Tab goes
  Try again, then the controls, never onto buttons hidden under the sentence; Pause, full screen and Continue stay
  usable, and focus moves to the stage when the focused tap area or the Try again button goes away.
- **End card after a game (D-250).** When the scene hands over to the end card (the `{end:true}` jump), the end card,
  its Replay button and the page's "I didn't understand" bar and "back to questions" row ignore a **pointer** for 600 ms
  (`SCENE_END_HOLD_MS`, class `slide-end-hold`, `pointer-events: none`), so the second tap of a double tap on the last
  slide cannot land on "explain again" (a server write) or "show me". Keyboard and assistive technology are never held.
  It applies only when a scene ends in the end card (a mixed deck whose scene hands over to the next slide, and every
  non-scene deck, are unchanged); the learner run and the Studio preview share the code.
- **Continue** is always reachable, also in full screen. Leaving the scene early asks once ("খেলা শেষ করবে?") unless the
  child is on a slide that leaves the scene by itself.
- **Phones held upright:** a 16:9 slide is small in portrait. The player says so in words (turn the phone sideways,
  full screen) and asks the browser to lock landscape in full screen where it can; it never blocks the lesson.
- Repeating effects are capped at the minimum cycle above; a malformed effect is dropped, never guessed. The guard also
  runs the "Flicker and shake" check on every slide it parses and does not play what fails it, so that a scene written
  around the server still cannot strobe: an animation the check names is dropped and the check runs again until it
  names none; the `onEnter` steps of a layer named by the check are not played; in a step list named by the check the
  steps of the crowded layers are not played (the button stays tappable and its jump still works). The runtime plays
  `playableSlide(slide)` (the same check again, a second wall for a scene handed over without the guard), and
  `effectToAnimation` slows a lone fast effect to the shortest safe whole-millisecond cycle, or hands the browser a still
  movement when none up to 10 × 60 000 ms keeps the rule. Steps due at the same instant run in one go and only the last
  step of a layer counts (no intermediate frame, no false live-region announcement). Tapping a button over and over can
  still make a layer change faster than 6 times a second: that is a child's own action, not the scene's, and is not
  limited (D-248).
- Reduced motion: animations do not start; steps still run (feedback must appear) but never longer than 2.5 s. Steps
  are ordered by time before the cut, and a list squeezed to 2.5 s is judged again: a layer whose squeezed toggles
  would exceed 6 a second plays only its last step, at the cut.
- Nothing about playback is sent to the server (D-190). The scene is data: no `innerHTML`, no URLs from the scene.

## Conversion rules (author's browser)

- Slides in `p:sldIdLst` order; **hidden slides are kept** when something links to them, otherwise skipped.
- Links: shape-level and text-run `a:hlinkClick` with `ppaction://hlinksldjump` and `ppaction://hlinkshowjump?jump=`
  (`nextslide`, `previousslide`, `firstslide`, `lastslide`, `lastslideviewed` → `back`, `endshow` → `end`); a text link
  wins over a shape link on the same shape. External links are dropped with a note.
- Timing: `interactiveSeq` with `onClick` on a shape → steps from `p:set style.visibility` (time = effect delay +
  behaviour delay); entrance-first shapes start hidden; emphasis effects → animations (`animScale`, `animEffect fade`,
  `animRot`); main-sequence effects that wait for a click on the slide, and every other behaviour, are reported.
- Tap area: the shape box when the shape paints something (a button), else the visible text with at least 96 × 64.
  A link or click area on a shape that starts hidden gets `hotspot.layer` set to that shape's layer.
- **A slide with no way forward.** PowerPoint advances on a click unless the slide says it does not (`advClick="0"`).
  A kept slide none of whose hotspots jumps gets a full-slide "next slide" hotspot, drawn first so every real button is
  on top of it (the last such slide: leave the scene). With `advClick="0"` nothing is added and the author is told in
  words that the slide offers no way forward. The label is worded in the deck's own language (Bangla or English), not
  fixed Bangla.
- Shapes hidden in PowerPoint's Selection Pane are not drawn. A shape the renderer could only draw as a placeholder
  ("Render Error", "Image not found", …) is reported, never silently baked into a child's picture. A shape drawn above
  an animated or revealed shape stays above it (it joins the layers while the limits allow, else the author is told).
- Text copied into `alt` and `label`: web addresses removed, `<` `>` written full-width, cut at a word when one lies near the end (else at a character) so that they fit the
  limits; **never the speaker notes** (they are for the teacher and may hold the answers) and never the text of shapes
  that start hidden, nor of shapes inside a group that starts hidden (a revealed "correct!" would be read out before the
  child answers). A shape or group that an automatic Appear shows at the start also starts hidden, so a slide whose only
  text is there gets "স্লাইড N" and `alt_missing` (open for the owner: whether that text should be read out). A shape's
  name in a note has invisible and bidirectional-control characters removed and is cut to 200 characters.
- `alt` per slide: what is visible when the slide appears (pictures' own descriptions and the slide's text), else
  "স্লাইড N" / "Slide N"; `altAuto: true` always. The Studio preview lists the derived text under each slide for the
  reviewer (four-eyes).
- Fonts: the importer's mapping (Unicode Bangla fonts → Hind Siliguri). Text layout can differ slightly from
  PowerPoint; the author's preview is the check.
- **Motion safety.** The converter runs the "Flicker and shake" check on every slide it builds and never emits a scene
  the server would refuse. A deck whose own timing breaks the rule (a PowerPoint effect list that flashes faster than 3
  times a second) is changed as little as possible and the author is told in a `motion_calmed` warning that the
  converter changed what PowerPoint does. An effect that is too fast alone gets the shortest whole-millisecond cycle
  that passes (never below the 400 ms floor; a fixed repeat then runs proportionally fewer cycles). The "shortest
  cycle" is exact only for an effect that is too fast on its own: beside other effects the search steps by a tenth and
  can skip a narrow valid stretch, and the effect is then left out (see "Not covered"). If it still clashes
  with other effects on its layer, a single beat starts later and a continuing effect slows; beside an endless effect (or
  one with more than 16 cycles) a beat waits or slows within the looked-at part of that effect, ending a whole window
  before it, and is otherwise left out; if nothing within 60 s works, it is left out. Show/hide steps keep their instants (the last of several steps at one instant wins, a step that
  repeats the state is dropped, toggles are spaced so no seventh falls in 1000 ms) and the layer's fades give way to
  them. The converter looks no further than the server's 16-cycle horizon. The owner's deck (Pulse, Teeter, the banner)
  needs no change. The check itself is the player's pure module `components/slides/scene/sceneMotion.ts`, imported by
  the converter, so the converter, the player's guard and the server follow the same vectors.
- **Hotspot limit.** When a slide has more than 24 tap areas, those that lead somewhere (a jump) are kept first, then
  step-only ones, in reading order; the author is told which tap areas were dropped (`link_unresolved`).
- **Text that leaves its shape.** A layer's picture holds text that sticks out of its shape (the picture is padded by
  the larger of 10 px and the overhang, on both sides, so it stays centred on the shape); `text_overflow` is a warning
  when the text leaves the slide, else information.
- **Rewind.** A turn or a fade with "rewind when done" plays there and back (a mirrored cycle, `dur` and cycle doubled);
  one that would need more than 8 keyframes or 60 s, or several turns where some rewind, is refused with a note.
- **Sizes.** A layer or a PNG base above 2.5 MiB is retaken at 0.7, then 0.5 of the pixel ratio (a JPEG base is not
  retaken); a layer still above 2.5 MiB but within the upload's 5 MiB goes up and the server may refuse it. Text links
  are read up to 100 per shape and 1000 per slide (`link_unresolved` when the cap is hit).
- **Slide text for screen readers.** Text that comes only from a slide's own jump-only buttons ("Next") is not the
  slide's text: such a slide gets "স্লাইড N" and `alt_missing`. A slide whose text is in a legacy Bijoy (*MJ) font gets
  "স্লাইড N" and the `legacy_font` warning. A part that starts hidden and that no carried-over click or entry step can
  show stays hidden and is reported as `reveal_lost`; tap areas on such a part are ignored, so the slide still gets its
  "next" area. Shapes hidden in the Selection Pane are not drawn, group children included.
- **Notes the Studio words.** `animation_unsupported`, `transition_ignored`, `narration_ignored`, `video_ignored`,
  `link_unresolved`, `link_external_ignored`, `link_program_ignored`, `link_action_unknown`, `shape_in_group`,
  `text_overflow`, `alt_missing`, `hidden_slide_kept`, `slide_no_way_forward`, `shape_placeholder`, `layer_order`,
  `text_cleaned`, `legacy_font`, `reveal_lost`, `motion_calmed`, `picture_external` (a picture linked from the internet
  instead of saved inside the file is never fetched and is left out; one note per slide, the count only in the English
  detail) — each with Bangla and English wording under
  `authoring.scene.notes.<code>`.
- Macros (`.pptm`), `.ppt` and encrypted decks are refused as before. Nothing from the file is kept.

## Reserved for later (not in v1; unknown keys are refused until a version bump)

Per-slide narration (`audio` + `transcript`, MP3 ≤ 4 MB, D-138/D-187), transitions (`cut`/`fade`, others fall back to
`fade`), Morph (falls back to `fade`), video (excluded by D-179 until decided).

## Test plan

Vitest: parser (links, timing), builder (layers, base, dedupe, tap areas, notes), uploader, player runtime, Studio
upload flow, and the motion vectors (`tests/Fixtures/scene/motion-cases.json`) against the player's guard and the
converter. Pest: validator (every limit and refusal, the motion vectors with code and path), save and load round trip,
hash stability, publish closure, delivery shape, learner media authorisation. Playwright (real Chromium): the robot-mission fixture
through Studio → review → publish → a student plays Start, a wrong answer, a right answer, to the end, and the loading, lost and
stalled picture (a picture held for 10 s: the note, `inert` tap areas, Tab going Try again then Pause, focus on the stage, a
late arrival, Try again against a hung request), the double tap on the last slide and the end card
(`tests/e2e/panels/scene-decks.spec.ts`, serial; the page scrolls smoothly, so a test waits for the scroll to stop before it
reads a tap point); PHP/TypeScript parity fixtures in `tests/Fixtures/scene/`
(`robot-mission`, `edge-cases`, `text-cases`, `motion-converted` — the calmed deck of fast effects — and
`motion-cases`; the first four are checked by `SceneConverterParityTest` and `sceneParity.spec.ts`, the motion vectors by `SceneValidatorTest`, `sceneMotionVectors.spec.ts`, `motion.spec.ts` and the converter's invariants); the older PowerPoint picture-import tests of
`tests/e2e/panels/decks.spec.ts` were replaced there by picture-importer equivalents (the PowerPoint upload of the
Studio is the scene importer). Fixture: `tests/Fixtures/pptx/robot-mission-scene.pptx`, generated by
`scripts/make-pptx-scene-fixture.mjs`.

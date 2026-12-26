---
name: vth-interactive-pptx
description: Use when changing, debugging, testing or reviewing VTH's interactive PowerPoint viewing ("scene decks"): the one-button .pptx upload that the author's browser converts into an inert scene, and the student player that plays it like PowerPoint presentation mode. Covers the rules that must not break, where the code lives, the three implementations that must agree, the player behaviours to keep, how to test, and the pitfalls already found. Trigger on scene deck, scene JSON, SceneBoard, SceneValidator, sceneMotion, the .pptx converter, hotspot, layer, animation, "Try again" picture, or the slide player.
---

# VTH interactive PowerPoint viewing (O-16)

Owner decision O-16 (2026-11-03), decisions D-236 to D-250. Full design: `docs/interactive-slides.md` (read it before
a non-trivial change). Status and figures: `docs/HANDOFF.md` ("Interactive PowerPoint slides"). Open owner questions:
`docs/decisions.md`, "Open for the owner (O-16)".

## What it is

An author uploads a `.pptx` with one button, no per-slide captions, pictures or options. The **author's browser**
converts it into a **scene**: per slide a base picture, transparent layers, tap areas (hotspots), animations and
show/hide steps. A student's player plays that scene like PowerPoint's presentation mode for game-like decks: Start
and Next, tap an answer, feedback, animations, slide jumps, end card.

## Rules that must not break

1. **The server never opens a `.pptx`**, and a child's phone never runs code from the file. A scene is inert JSON,
   validated by the server (`SceneValidator`) and re-checked by the player (`sceneGuard.ts`).
2. **Slide-game feedback is ungraded.** Nothing is sent, recorded or earned. Mastery comes from the server-graded
   check questions (D-147, D-154).
3. **Not in v1:** recorded narration, slide transitions, video, Morph. The converter reports them to the author.
4. **The motion rule (D-244, D-248)** limits flashing and shaking: at most 3 flashes a second per layer, amplitude
   thresholds, a 16-cycle look-ahead. It guards against accident, not against a hand-written hostile scene; the gaps
   are listed under "Not covered" in the docs, so do not claim more.
5. All of `CLAUDE.md` applies: no hard-coded visible text (`resources/js/i18n`, Bangla first), authorization only in
   Laravel, never print `.env`, no new packages without approval, nothing destructive against `vth_platform`.

## Where it lives

| Part | Path |
| --- | --- |
| Scene contract (TypeScript) | `resources/js/components/slides/scene/types.ts` |
| Player | `resources/js/components/slides/scene/` (`SceneBoard.vue`, `useSceneRuntime.ts`, `sceneEffects.ts`, `sceneGuard.ts`, `sceneMotion.ts`, `scene.css`) and `components/slides/SlidePlayer.vue`, `SlideControls.vue`, `learning/LessonPlayer.vue` |
| Converter (author's browser, lazy) | `resources/js/components/authoring/slides/scene/` (`convert.ts`, `build.ts`, `slideXml.ts`, `motion.ts`, `text.ts`, `upload.ts`) |
| Studio | `SceneDeckImporter.vue`, `SceneDeckStrip.vue`, `SceneRowEditor.vue` under `components/authoring/slides/` |
| Server | `app/Modules/Content/Slides/{SceneValidator,SceneMotion,SceneMedia,SceneResult}.php`, plus the slide save, load, hash and delivery edits; `Learning/Http/Controllers/LearnerMediaController.php` streams the pictures |
| Strings | `resources/js/i18n/locales/{bn,en}/slides.json` and `authoring.json`, `lang/{bn,en}/content.php` |
| Fixtures | `tests/Fixtures/scene/` (robot-mission, edge-cases, text-cases, motion-converted, motion-cases) and `tests/Fixtures/pptx/robot-mission-scene.pptx` (made by `scripts/make-pptx-scene-fixture.mjs`) |

## Three implementations must agree

The motion rule exists three times: PHP `SceneMotion.php`, the player's `sceneMotion.ts`, and the converter's
`motion.ts`. They are held together by `tests/Fixtures/scene/motion-cases.json` (82 vectors). Limits (40 slides, 12
layers, 24 hotspots, 24 animations per slide, 150 pictures, 200 KiB JSON) also live in PHP and TypeScript. Change one
and you change all of them, the vectors and the docs. `SceneConverterParityTest` and `sceneParity.spec.ts` check the
converter's output against the server.

Nothing outside the converter folder may import the converter statically (`packageImports.spec.ts`); the student
bundle must carry none of it.

## Player behaviours to keep

- **Settle time:** for 350 ms (`SCENE_SETTLE_MS`) after a jump or after an uncached base picture arrives, a *pointer*
  tap on a jumping button is ignored. Keyboard and screen-reader activation (a click with `detail` 0) never is.
- **Loading placeholder** after 200 ms; a finger is ignored while the picture is loading or lost.
- **Lost or stalled picture:** `error`, or 10 s with no answer (`SCENE_PICTURE_STALL_MS`), shows a note with "Try
  again", announced once; tap areas are `inert`; a late arrival recovers the slide. "Try again" asks under
  `?try=N`, because Chromium joins a new `<img>` of the same address to a request that still hangs (usually the
  previous slide's look-ahead image). A new slide goes back to its plain address.
- **`hnext`** (`SCENE_NEXT_HOTSPOT_KEY`) is the converter's whole-slide "next" button: a background button, first in
  reading order, no pointer events, gets a tap only when no real button is in reach (44 px).
- **End card hold:** 600 ms (`SCENE_END_HOLD_MS`) after a scene hands over to the end card, so a double tap on the
  last slide cannot press "explain again".
- Reduced motion and the "Pause animations" button stop every effect; answer steps still show and hide.

## Database

The `scene` column and the CHECKs come from `database/migrations/2026_11_03_100001_add_scene_to_content_slides.php`.
It was found already applied on `vth_platform` on 2026-11-10 (see `docs/database-safety.md`, "Found applied"). Any
further schema change is a new fix-forward migration, presented to the owner first (CLAUDE.md rule 3). Tests use
`vth_platform_test` only.

## How to test

```sh
npx vitest run resources/js/components/slides resources/js/components/authoring    # scene player and converter
php artisan test --filter=Scene                                                      # server, parity, delivery
npm run build && npm run test:e2e -- tests/e2e/panels/scene-decks.spec.ts --project=panels   # real Chromium, ~8 min
```

Run only **one** PHP or Playwright job at a time (they share `vth_platform_test`). MySQL must be running. The e2e
spec is serial and needs a fresh build. The full suites: `php artisan test` (about 21 minutes) and `npm run test:e2e`
(about 54 minutes). Test runs wipe the browser-test accounts; recreate them with
`APP_ENV=testing DB_DATABASE=vth_platform_test php artisan vth:testing:auth-accounts` (it refuses anything else).

## Pitfalls already found

- jsdom has no Tab key and no `inert` property; the specs walk the DOM instead (`tabStops` in `SceneSlide.spec.ts`).
- The page scrolls smoothly: in Playwright wait for the scroll to stop before you read a tap point.
- A background `hnext` button is click-through by design; a finger on it meets `scene-stage`.
- The Write and Edit tools decode backslash-u sequences in text; `converter/text.ts` was broken once this way.
- Converting the owner's 12-slide deck takes about 30 seconds on the single-threaded dev server.
- Fake timers: a `setTimeout` is not run until you advance time; check `vi.getTimerCount()` for leaks.
- Say honestly what was not tested: real touch devices, TalkBack and VoiceOver, native full screen, a real slow link.

## Verify, do not trust reports

Check an agent's "fixed" or "implemented" in the code and run the tests yourself before reporting or committing. A
test that cannot fail proves nothing: break the code (a mutation) and see it fail.

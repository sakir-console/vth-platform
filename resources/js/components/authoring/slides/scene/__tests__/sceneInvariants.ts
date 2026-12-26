/**
 * What the converter itself guarantees about every scene it makes (owner decision O-16): keys valid and unique,
 * everything a key names exists on its slide, the counts within SCENE_LIMITS, every text already the plain words
 * `cleanText` leaves, every effect shaped as the contract says. It is NOT a second copy of the server's rules: the
 * server's `SceneValidator` is the oracle, and it is fed the committed parity files (tests/Fixtures/scene/*.json)
 * that `sceneParity.spec.ts` keeps equal to the converter's output.
 *
 * The motion rule (nothing flashes or shakes more than 3 times a second, D-248) is the player's pure module
 * `sceneMotion.ts`, which the shared vectors (tests/Fixtures/scene/motion-cases.json) hold equal to the server's: every
 * scene a converter test makes is judged by it.
 *
 * It returns the problems it finds, as readable lines; an empty list means the converter kept its promises.
 */
import { cleanText } from '@/components/authoring/slides/scene/text';
import { slideMotionProblems } from '@/components/slides/scene/sceneMotion';
import { SCENE_LIMITS, type Scene, type SceneEffect, sceneMediaRefs } from '@/components/slides/scene/types';

const KEY = SCENE_LIMITS.keyPattern;

function keyframes(problems: string[], where: string, frames: [number, number][], max: number, min: number): void {
    if (frames.length < SCENE_LIMITS.minKeyframes || frames.length > SCENE_LIMITS.fadeKeyframes) {
        problems.push(`${where}: ${frames.length} keyframes`);

        return;
    }

    if (frames[0]![0] !== 0 || frames.at(-1)![0] !== 1) {
        problems.push(`${where}: does not run from offset 0 to 1`);
    }

    frames.forEach(([offset, value], index) => {
        if (index > 0 && offset <= frames[index - 1]![0]) {
            problems.push(`${where}: offsets do not strictly ascend`);
        }

        if (value < min || value > max) {
            problems.push(`${where}: value ${value} outside ${min} to ${max}`);
        }
    });
}

function effect(problems: string[], where: string, value: SceneEffect): void {
    const times = [value.dur, value.delay];

    if (times.some((time) => !Number.isFinite(time) || time < 0 || time > SCENE_LIMITS.maxMs) || value.dur < 1) {
        problems.push(`${where}: a time outside 0 to ${SCENE_LIMITS.maxMs} ms`);
    }

    if (
        value.repeat !== 'indefinite' &&
        !(Number.isInteger(value.repeat) && value.repeat >= 1 && value.repeat <= SCENE_LIMITS.maxRepeat)
    ) {
        problems.push(`${where}: repeat ${String(value.repeat)} is not a whole number or indefinite`);
    }

    if ((value.repeat === 'indefinite' || value.repeat > 1) && value.dur < SCENE_LIMITS.minCycleMs) {
        problems.push(`${where}: a repeating cycle of ${value.dur} ms is faster than ${SCENE_LIMITS.minCycleMs}`);
    }

    if (value.kind === 'scale') {
        if (value.by.some((factor) => !(factor >= 0.1 && factor <= 4))) {
            problems.push(`${where}: scale outside 0.1 to 4`);
        }
    } else if (value.kind === 'fade') {
        keyframes(problems, `${where}.keyframes`, value.keyframes, 1, 0);
    } else {
        keyframes(problems, `${where}.keyframes`, value.keyframes, 360, -360);
    }
}

type Box = { x: number; y: number; w: number; h: number };

export function sceneInvariants(scene: Scene): string[] {
    const problems: string[] = [];
    const slideKeys = new Set<string>();

    if (scene.slides.length < 1 || scene.slides.length > SCENE_LIMITS.slides) {
        problems.push(`scene: ${scene.slides.length} slides`);
    }

    for (const slide of scene.slides) {
        if (!KEY.test(slide.key) || slideKeys.has(slide.key)) {
            problems.push(`slide ${slide.key}: key invalid or used twice`);
        }

        slideKeys.add(slide.key);
    }

    if (!slideKeys.has(scene.start)) {
        problems.push('scene.start: not a slide of the scene');
    }

    const clean = (name: string, text: string | null, max: number, needed: boolean) => {
        if (text === null) {
            if (needed) {
                problems.push(`${name}: missing`);
            }

            return;
        }

        if (text === '' || cleanText(text, max).text !== text) {
            problems.push(`${name}: "${text}" is not plain words as cleanText leaves them`);
        }
    };
    const box = (name: string, { x, y, w, h }: Box) => {
        const o = SCENE_LIMITS.overhang;

        if (![x, y, w, h].every(Number.isFinite) || w < 4 || h < 4) {
            problems.push(`${name}: box too small or not finite`);
        }

        if (x < -o || y < -o || x + w > scene.size.w + o || y + h > scene.size.h + o) {
            problems.push(`${name}: box overhangs`);
        }
    };

    for (const slide of scene.slides) {
        const where = `slide ${slide.key}`;
        const layerKeys = new Set<string>();
        const hotspotKeys = new Set<string>();

        clean(`${where}.alt`, slide.alt, SCENE_LIMITS.altChars, true);

        if (slide.layers.length > SCENE_LIMITS.layersPerSlide) {
            problems.push(`${where}: ${slide.layers.length} layers`);
        }

        if (slide.hotspots.length > SCENE_LIMITS.hotspotsPerSlide) {
            problems.push(`${where}: ${slide.hotspots.length} hotspots`);
        }

        if (slide.animations.length > SCENE_LIMITS.animationsPerSlide) {
            problems.push(`${where}: ${slide.animations.length} animations`);
        }

        if (slide.onEnter.length > SCENE_LIMITS.onEnterSteps) {
            problems.push(`${where}: ${slide.onEnter.length} onEnter steps`);
        }

        for (const layer of slide.layers) {
            if (!KEY.test(layer.key) || layerKeys.has(layer.key)) {
                problems.push(`${where}.layer ${layer.key}: key invalid or used twice`);
            }

            layerKeys.add(layer.key);
            box(`${where}.layer ${layer.key}`, layer);
            clean(`${where}.layer ${layer.key}.label`, layer.label, SCENE_LIMITS.labelChars, false);
        }

        const step = (name: string, { at, layer }: { at: number; layer: string }) => {
            if (!(at >= 0 && at <= SCENE_LIMITS.maxMs)) {
                problems.push(`${name}: time ${at}`);
            }

            if (!layerKeys.has(layer)) {
                problems.push(`${name}: layer ${layer} is not a layer of the slide`);
            }
        };

        for (const hotspot of slide.hotspots) {
            const name = `${where}.hotspot ${hotspot.key}`;

            if (!KEY.test(hotspot.key) || hotspotKeys.has(hotspot.key)) {
                problems.push(`${name}: key invalid or used twice`);
            }

            hotspotKeys.add(hotspot.key);
            box(name, hotspot);
            clean(`${name}.label`, hotspot.label, SCENE_LIMITS.labelChars, true);

            if (hotspot.jump === null && hotspot.steps.length === 0) {
                problems.push(`${name}: neither a jump nor steps`);
            }

            if (hotspot.steps.length > SCENE_LIMITS.stepsPerHotspot) {
                problems.push(`${name}: ${hotspot.steps.length} steps`);
            }

            if (hotspot.jump !== null && 'to' in hotspot.jump && !slideKeys.has(hotspot.jump.to)) {
                problems.push(`${name}: jumps to ${hotspot.jump.to}`);
            }

            if (hotspot.layer !== null && !layerKeys.has(hotspot.layer)) {
                problems.push(`${name}: sits on layer ${hotspot.layer}`);
            }

            hotspot.steps.forEach((value, index) => step(`${name}.steps[${index}]`, value));
        }

        slide.animations.forEach((animation, index) => {
            if (!layerKeys.has(animation.layer)) {
                problems.push(`${where}.animations[${index}]: layer ${animation.layer}`);
            }

            effect(problems, `${where}.animations[${index}]`, animation.effect);
        });
        slide.onEnter.forEach((value, index) => step(`${where}.onEnter[${index}]`, value));

        for (const problem of slideMotionProblems(slide)) {
            problems.push(`${where}: ${problem.code} at ${problem.path} (more than 3 flashes or shakes a second)`);
        }
    }

    if (sceneMediaRefs(scene).length > SCENE_LIMITS.media) {
        problems.push('scene: more distinct pictures than allowed');
    }

    if (new TextEncoder().encode(JSON.stringify(scene)).length > SCENE_LIMITS.jsonBytes) {
        problems.push('scene: JSON larger than the limit');
    }

    return problems;
}

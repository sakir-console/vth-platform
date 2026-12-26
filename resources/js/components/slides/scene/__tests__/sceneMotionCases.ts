/**
 * The shared motion vectors (tests/Fixtures/scene/motion-cases.json) as the player's specs read them.
 *
 * The same file is read by Pest (`SceneValidatorTest`, the authority) and by the specs of the player's guard and of the
 * converter, so that the three implementations of the "Flicker and shake" rule (docs/interactive-slides.md) agree case
 * by case. A case is one slide with two layers: `l1` (from `layer`) and `l2` (a visible 100 x 100 layer), the
 * `animations` and `onEnter` lists as written, and one hotspot for every entry of `hotspotSteps`.
 */
import cases from '../../../../../../tests/Fixtures/scene/motion-cases.json';
import type { MotionCode } from '../sceneMotion';
import type { Scene, SceneAnimation, SceneJump, SceneSlide, SceneStep } from '../types';
import { hotspot, layer, slideOf } from './sceneFixtures';

export interface MotionCase {
    name: string;
    note: string;
    layer: { hidden: boolean; w: number; h: number };
    animations: SceneAnimation[];
    onEnter: SceneStep[];
    hotspotSteps: SceneStep[][];
    /** `'ok'`, or the one code the slide must be refused with. */
    expect: 'ok' | MotionCode;
    /** The path inside the slide of that one error; `''` when ok. */
    path: string;
}

export const MOTION_CASES: readonly MotionCase[] = cases as unknown as MotionCase[];

/** The slide of a case. `jump` is what every hotspot does besides its steps (the server's harness gives none). */
export function motionSlide(motionCase: MotionCase, jump: SceneJump | null = null): SceneSlide {
    const copy = structuredClone(motionCase);

    return slideOf('s1', {
        layers: [
            layer('l1', { x: 0, y: 0, w: copy.layer.w, h: copy.layer.h, hidden: copy.layer.hidden }),
            layer('l2', { x: 0, y: 0, w: 100, h: 100 }),
        ],
        hotspots: copy.hotspotSteps.map((steps, index) =>
            hotspot(`h${index + 1}`, 'ক', { x: 0, y: 0, w: 100, h: 100, jump, steps }),
        ),
        animations: copy.animations,
        onEnter: copy.onEnter,
    });
}

/** A scene of the case's slide alone. */
export function motionScene(motionCase: MotionCase, jump: SceneJump | null = { end: true }): Scene {
    return { v: 1, size: { w: 1280, h: 720 }, start: 's1', slides: [motionSlide(motionCase, jump)] };
}

/** The case with this name; throws when there is none, so a renamed vector fails loudly. */
export function motionCase(name: string): MotionCase {
    const found = MOTION_CASES.find((candidate) => candidate.name === name);

    if (found === undefined) {
        throw new Error(`There is no motion vector named "${name}".`);
    }

    return found;
}
